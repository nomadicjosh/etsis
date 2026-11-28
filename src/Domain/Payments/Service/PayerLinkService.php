<?php

declare(strict_types=1);

namespace Domain\Payments\Service;

use Domain\Admissions\Repository\AdmissionsRepository;
use Domain\Audit\Repository\AuditTrail;
use Domain\Communications\Service\MessageCipher;
use Domain\Finance\Repository\AccountRepository;
use Domain\Finance\Repository\LedgerControlRepository;
use Domain\Finance\ValueObject\AccountId;
use Domain\Finance\ValueObject\LedgerSchema;
use Domain\Shared\EventSourcing\EventContext;
use Domain\Shared\EventSourcing\HistoricalEventEvidence;
use Domain\Shared\Exception\AccessDeniedException;
use Domain\Shared\Exception\ConcurrentModificationException;
use Domain\Shared\Persistence\UnitOfWork;
use Domain\Shared\Security\StudentAccess;
use Domain\Shared\Service\Clock;
use Domain\Shared\ValueObject\EntityId;

final readonly class PayerLinkService
{
    public function __construct(
        private PaymentSharingLedger $sharing,
        private AccountRepository $accounts,
        private AdmissionsRepository $people,
        private \Domain\Registration\Repository\RegistrationRepository $registrations,
        private LedgerControlRepository $controls,
        private StudentAccess $access,
        private UnitOfWork $transactions,
        private AuditTrail $audit,
        private Clock $clock,
        private MessageCipher $cipher,
        private HistoricalEventEvidence $evidence,
        private GatewayPolicy $policy,
    ) {
    }
    /** Internal canonical account scope; public callers still need an authenticated grant. */
    public function scope(EntityId $id): array
    {
        $account = $this->accounts->get(new AccountId($id->value));
        $student = $this->people->student($account->studentId());
        $person = $this->people->person($student->personId);
        $owner = $person->ownerUserId ?? throw new AccessDeniedException();
        return [
            "account" => $account,
            "student" => $student,
            "person" => $person,
            "owner" => $owner,
            "term" => $this->registrations->term($account->termId()),
        ];
    }
    private function owned(EntityId $id): array
    {
        $actor = $this->access->authenticatedUserId();
        $s = $this->scope($id);
        if ($s["owner"]->value !== $actor->value) {
            throw new AccessDeniedException();
        }
        return $s;
    }
    public function lock(array $scope): void
    {
        $this->registrations->lockPerson($scope["person"]->id);
        $this->registrations->lockStudent($scope["student"]->id);
        $this->controls->lock();
    }
    public function view(EntityId $account): array
    {
        $s = $this->owned($account);
        $r = $this->sharing->load("link", $account);
        $url = null;
        $status = $r["definition"]["status"] ?? "none";
        if ($status === "active") {
            try {
                $this->authorized($r);
            } catch (AccessDeniedException) {
                $status = "revoked";
            }
        }
        if ($status === "active") {
            $row = $this->sharing->records->link($account);
            $token = $this->cipher->open($row["sealed_token"] ?? "");
            if (
                !hash_equals(
                    $r["definition"]["token_hash"],
                    hash("sha256", $token),
                )
            ) {
                throw new \Domain\Shared\EventSourcing\CorruptHistoryException();
            }
            $base =
            $this->policy->baseUrl() ??
            throw new \DomainException(
                "A canonical HTTPS address is required for payer links.",
            );
            $url =
            rtrim($base, "/") . "/payer/#" . $account->value . "." . $token;
        }
        $this->owned($account);
        return [
            "account_id" => $account->value,
            "version" => $r["version"] ?? 0,
            "status" => $status,
            "url" => $url,
            "term_id" => $s["account"]->termId()->value,
            "operation_id" => EntityId::generate()->value,
        ];
    }
    public function review(
        EntityId $account,
        int $version,
        string $action,
    ): array {
        $s = $this->owned($account);
        $r = $this->sharing->load("link", $account);
        if (
            ($r["version"] ?? 0) !== $version ||
            !in_array($action, ["regenerate", "revoke"], true) ||
            ($action === "revoke" &&
                ($r["definition"]["status"] ?? null) !== "active")
        ) {
            throw new ConcurrentModificationException();
        }
        $secret = rtrim(
            strtr(base64_encode(random_bytes(32)), "+/", "-_"),
            "=",
        );
        $d = [
            "account_id" => $account->value,
            "student_id" => $s["student"]->id->value,
            "person_id" => $s["person"]->id->value,
            "owner_id" => $s["owner"]->value,
            "term_id" => $s["account"]->termId()->value,
            "status" => $action === "revoke" ? "revoked" : "active",
            "token_hash" => hash("sha256", $secret),
        ];
        $p = [
            "purpose" => "payer.link.review",
            "definition" => $d,
            "secret" => $secret,
            "version" => $version,
            "actor" => $s["owner"]->value,
            "operation" => EntityId::generate()->value,
            "issued" => $this->clock->now()->getTimestamp(),
        ];
        $this->owned($account);
        return [
            "action" => $action,
            "review_token" => $this->cipher->seal(
                json_encode($p, JSON_THROW_ON_ERROR),
            ),
        ];
    }
    public function confirm(string $token): array
    {
        $actor = $this->access->authenticatedUserId();
        try {
            $p = json_decode(
                $this->cipher->open($token),
                true,
                12,
                JSON_THROW_ON_ERROR,
            );
            if (
                ($p["purpose"] ?? null) !== "payer.link.review" ||
                $p["actor"] !== $actor->value ||
                !is_int($p["issued"])
            ) {
                throw new \InvalidArgumentException();
            }
        } catch (\Throwable) {
            throw new AccessDeniedException();
        }
        $id = new EntityId($p["definition"]["account_id"]);
        return $this->transactions->run(function () use (
            $id,
            $actor,
            $p,
        ): array {
            $s = $this->owned($id);
            $this->lock($s);
            $s = $this->owned($id);
            $operation = new EntityId($p["operation"]);
            $old = $this->evidence->operationEvents($operation);
            if ($old !== null) {
                if (
                    !(
                        $old[0]->event instanceof
                        \Domain\Payments\Event\PayerLinkWasRecorded
                    ) ||
                    $old[0]->context->actor?->value !== $actor->value ||
                    LedgerSchema::hash(
                        $old[0]->event->payload()["definition"],
                    ) !== LedgerSchema::hash($p["definition"])
                ) {
                    throw new ConcurrentModificationException();
                }
                return ["accepted" => true];
            }
            $this->fresh($p);
            $r = $this->sharing->load("link", $id);
            if (
                ($r["version"] ?? 0) !== $p["version"] ||
                $s["owner"]->value !== $p["definition"]["owner_id"] ||
                $s["student"]->id->value !== $p["definition"]["student_id"] ||
                $s["person"]->id->value !== $p["definition"]["person_id"] ||
                $s["account"]->termId()->value !== $p["definition"]["term_id"]
            ) {
                throw new ConcurrentModificationException();
            }
            $reason =
                $p["definition"]["status"] === "active"
                    ? "Student authorized a replacement term-account payer link."
                    : "Student revoked term-account payer access.";
            $this->sharing->record(
                "link",
                $id,
                $p["definition"],
                $p["version"],
                new EventContext(
                    $actor,
                    $this->clock->now(),
                    $operation,
                    reason: $reason,
                ),
                $p["definition"]["status"] === "active"
                    ? $this->cipher->seal($p["secret"])
                    : null,
            );
            $this->audit->record(
                $actor,
                "payment.payer_link_" . $p["definition"]["status"],
                $id,
            );
            $this->fresh($p);
            $final = $this->owned($id);
            $written = $this->sharing->load("link", $id);
            if (
                $final["owner"]->value !== $actor->value ||
                LedgerSchema::hash($written["definition"]) !==
                    LedgerSchema::hash($p["definition"])
            ) {
                throw new ConcurrentModificationException();
            }
            return ["accepted" => true];
        });
    }
    private function fresh(array $p): void
    {
        $age = $this->clock->now()->getTimestamp() - $p["issued"];
        if ($age < 0 || $age >= 1200) {
            throw new ConcurrentModificationException();
        }
    }
    public function authenticate(
        EntityId $id,
        #[\SensitiveParameter] string $secret,
    ): array {
        $r = $this->sharing->load("link", $id);
        if (
            preg_match('/^[A-Za-z0-9_-]{43}$/D', $secret) !== 1 ||
            ($r["definition"]["status"] ?? null) !== "active" ||
            !hash_equals(
                $r["definition"]["token_hash"],
                hash("sha256", $secret),
            )
        ) {
            throw new AccessDeniedException();
        }
        $this->authorized($r);
        return $r;
    }
    public function authorized(array $claim): array
    {
        $r = $this->sharing->load("link", new EntityId($claim["id"]));
        if (
            ($r["event_id"] ?? null) !== $claim["event_id"] ||
            $r["definition"]["status"] !== "active"
        ) {
            throw new AccessDeniedException();
        }
        $s = $this->scope(new EntityId($r["id"]));
        $d = $r["definition"];
        if (
            $s["owner"]->value !== $d["owner_id"] ||
            $s["person"]->id->value !== $d["person_id"] ||
            $s["student"]->id->value !== $d["student_id"] ||
            $s["account"]->termId()->value !== $d["term_id"]
        ) {
            throw new AccessDeniedException();
        }
        return $s;
    }
}
