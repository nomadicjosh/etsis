<?php

declare(strict_types=1);

namespace Domain\Aid\Service;

use DateTimeZone;
use Domain\Access\Repository\AccessRepository;
use Domain\Admissions\Repository\AdmissionsRepository;
use Domain\Aid\Event\AidFundWasPublished;
use Domain\Aid\Event\AidPackageWasRecorded;
use Domain\Aid\ValueObject\AidReceipt;
use Domain\Aid\ValueObject\AidSchema;
use Domain\Audit\Repository\AuditTrail;
use Domain\Communications\Service\MessageCipher;
use Domain\Finance\Enum\EntryType;
use Domain\Finance\Repository\AccountRepository;
use Domain\Finance\Service\FinancialCommandPolicy;
use Domain\Finance\Service\LedgerControl;
use Domain\Finance\ValueObject\AccountId;
use Domain\Finance\ValueObject\LedgerSchema;
use Domain\Finance\ValueObject\Money;
use Domain\Registration\Repository\RegistrationRepository;
use Domain\Shared\EventSourcing\CorruptHistoryException;
use Domain\Shared\EventSourcing\HistoricalEventEvidence;
use Domain\Shared\EventSourcing\HistoryReadBudget;
use Domain\Shared\Exception\AccessDeniedException;
use Domain\Shared\Exception\ConcurrentModificationException;
use Domain\Shared\Exception\RecordNotFoundException;
use Domain\Shared\Persistence\UnitOfWork;
use Domain\Shared\Security\StudentAccess;
use Domain\Shared\Service\Clock;
use Domain\Shared\ValueObject\EntityId;

use function Codefy\Framework\Helpers\trans;

/** Institutional grants only. No ISIR/FTI, federal eligibility, cash draw or COD operation is implied. */
final readonly class AidService
{
    private function utcDate(): string
    {
        return $this->clock
            ->now()
            ->setTimezone(new DateTimeZone("UTC"))
            ->format("Y-m-d");
    }
    public function __construct(
        private AidLedger $aid,
        private AccountRepository $accounts,
        private AdmissionsRepository $admissions,
        private RegistrationRepository $registrations,
        private LedgerControl $control,
        private FinancialCommandPolicy $commands,
        private StudentAccess $access,
        private AccessRepository $roles,
        private UnitOfWork $transactions,
        private AuditTrail $audit,
        private Clock $clock,
        private MessageCipher $cipher,
        private HistoricalEventEvidence $evidence,
    ) {
    }

    private function actor(
        string $action = "read",
        string $mode = "staff",
        ?EntityId $expected = null,
    ): EntityId {
        $actor = $this->access->authenticatedUserId();
        if ($mode === "owner") {
            if (!in_array($action, ["read", "accept", "decline"], true)) {
                throw new AccessDeniedException();
            }
        } elseif ($mode === "staff") {
            $duties = ["sis:aid:read", "sis:finance:read", "sis:student:read"];
            if ($action === "funds") {
                $duties = [...$duties, "sis:aid:manage", "sis:finance:ledger"];
            } elseif (in_array($action, ["offer", "cancel"], true)) {
                $duties[] = "sis:aid:award";
            } elseif (in_array($action, ["disburse", "return"], true)) {
                $duties = [
                    ...$duties,
                    "sis:aid:disburse",
                    "sis:finance:post",
                    "sis:finance:ledger",
                ];
            } elseif ($action !== "read") {
                throw new AccessDeniedException();
            }
            foreach (array_unique($duties) as $duty) {
                if (
                    $this->access->requirePermission($duty)->value !==
                        $actor->value ||
                    !$this->roles->allows($actor->value, $duty)
                ) {
                    throw new AccessDeniedException();
                }
            }
        } else {
            throw new AccessDeniedException();
        }
        if ($expected !== null && $expected->value !== $actor->value) {
            throw new AccessDeniedException();
        }
        return $actor;
    }

    private function scope(EntityId $id, string $mode, EntityId $actor): array
    {
        $row =
        $this->aid->records->account($id) ??
        throw new RecordNotFoundException();
        $student = $this->admissions->student(new EntityId($row["student_id"]));
        $person = $this->admissions->person($student->personId);
        if (
            $mode === "owner" &&
            $person->ownerUserId?->value !== $actor->value
        ) {
            throw new AccessDeniedException();
        }
        $account = $this->accounts->get(
            new AccountId($id->value),
            new HistoryReadBudget(),
        );
        if (
            $account->studentId()->value !== $student->id->value ||
            $account->termId()->value !== $row["term_id"] ||
            $account->balance()->currency !== $row["currency"]
        ) {
            throw new CorruptHistoryException();
        }
        return [
            "account" => $account,
            "student" => $student,
            "person" => $person,
            "term" => $this->registrations->term($account->termId()),
        ];
    }

    private function issue(
        string $action,
        EntityId $id,
        int $version,
        array $d,
        string $reason,
        EntityId $actor,
        string $mode,
        array $basis = [],
    ): array {
        $p = [
            "purpose" => "institutional.aid",
            "action" => $action,
            "id" => $id->value,
            "version" => $version,
            "definition" => $d,
            "reason" => $this->commands->reason($reason),
            "actor" => $actor->value,
            "mode" => $mode,
            "basis" => $basis,
            "operation" => EntityId::generate()->value,
            "issued" => $this->clock->now()->getTimestamp(),
        ];
        $this->actor($action, $mode, $actor);
        return [
            "id" => $id->value,
            "operation_id" => $p["operation"],
            "decision_version" => $version + 1,
            "definition" =>
                $mode === "owner" ? $this->publicDefinition($d) : $d,
            "basis" => $mode === "owner" ? [] : $basis,
            "review_token" => $this->cipher->seal(
                json_encode($p, JSON_THROW_ON_ERROR),
            ),
        ] + ($mode === "staff" ? ["reason" => $p["reason"]] : []);
    }

    public function fund(EntityId $id): array
    {
        $actor = $this->actor();
        $record = $this->aid->load("funds", $id) ?? throw new RecordNotFoundException();
        $this->actor(expected: $actor);
        return $record;
    }

    public function funds(?EntityId $after = null): array
    {
        $actor = $this->actor();
        $rows = $this->aid->records->page("funds", after: $after);
        $items = [];
        foreach ($rows as $row) {
            $items[] = $this->aid->load("funds", new EntityId($row["id"])) ?? throw new RecordNotFoundException();
        }
        $this->actor(expected: $actor);
        return [
            "items" => array_slice($items, 0, 20),
            "after" => $after?->value,
            "next_after" => count($rows) > 20 ? $rows[19]["id"] : null,
        ];
    }

    public function chart(string $currency, ?EntityId $after = null): array
    {
        $actor = $this->actor("funds");
        new Money(0, $currency);
        $rows = $this->aid->records->chart($currency, $after);
        $this->actor("funds", expected: $actor);
        return [
            "items" => array_slice($rows, 0, 20),
            "next_after" => count($rows) > 20 ? $rows[19]["id"] : null,
        ];
    }

    public function reviewFund(
        ?EntityId $id,
        int $version,
        array $input,
        string $reason,
    ): array {
        $actor = $this->actor("funds");
        $id ??= EntityId::generate();
        $old = $this->aid->load("funds", $id);
        if (($old["version"] ?? 0) !== $version || $version >= 64) {
            throw new ConcurrentModificationException();
        }
        $a = $this->control->records->account($input["liability_id"]);
        $currency = $input["currency"];
        new Money(0, $currency);
        if (
            $a["kind"] !== "liability" ||
            $a["currency"] !== $currency ||
            ($old !== null && $old["definition"]["currency"] !== $currency)
        ) {
            throw new \DomainException(
                trans("Select a liability account in the award currency."),
            );
        }
        $d = [
            "name" => trim($input["name"]),
            "currency" => $currency,
            "source" => "institutional_grant",
            "liability" => array_intersect_key(
                $a,
                array_flip(["id", "code", "title"]),
            ),
            "verify_enrollment" => $input["verify_enrollment"],
            "active" => $input["active"],
        ];
        AidSchema::fund($d);
        return $this->issue(
            "funds",
            $id,
            $version,
            $d,
            $reason,
            $actor,
            "staff",
        );
    }

    public function reviewOffer(
        EntityId $account,
        array $input,
        string $reason,
    ): array {
        $actor = $this->actor("offer");
        $scope = $this->scope($account, "staff", $actor);
        if (
            !array_is_list($input["lines"]) ||
            count($input["lines"]) < 1 ||
            count($input["lines"]) > 10
        ) {
            throw new \InvalidArgumentException(
                trans("Choose one to ten institutional awards."),
            );
        }
        $lines = [];
        $sum = 0;
        foreach ($input["lines"] as $line) {
            $fund =
            $this->aid->load("funds", new EntityId($line["fund_id"])) ??
            throw new RecordNotFoundException();
            $lines[] = [
                "fund_id" => $fund["id"],
                "fund_version" => $fund["version"],
                "fund_event_id" => $fund["event_id"],
                "fund" => $fund["definition"],
                "minor" => $line["minor"],
            ];
            $sum += $line["minor"];
        }
        usort(
            $lines,
            static fn(array $a, array $b): int => strcmp(
                $a["fund_id"],
                $b["fund_id"],
            ),
        );
        $d = [
            "account_id" => $account->value,
            "student_id" => $scope["student"]->id->value,
            "term_id" => $scope["account"]->termId()->value,
            "currency" => $scope["account"]->balance()->currency,
            "title" => trim($input["title"]),
            "terms" => trim($input["terms"]),
            "deadline" => $input["deadline"],
            "available_on" => $input["available_on"],
            "lines" => $lines,
            "total_minor" => $sum,
            "status" => "offered",
            "disbursement" => null,
            "return" => null,
        ];
        AidSchema::package($d);
        if ($d["deadline"] < $this->utcDate()) {
            throw new ConcurrentModificationException(
                trans("Choose an acceptance deadline that has not passed."),
            );
        }
        return $this->issue(
            "offer",
            EntityId::generate(),
            0,
            $d,
            $reason,
            $actor,
            "staff",
            $this->sources($d, "offer"),
        );
    }

    private function sources(array $d, string $action): array
    {
        $sources = [];
        if (in_array($action, ["offer", "disburse"], true)) {
            foreach ($d["lines"] as $line) {
                $fund =
                $this->aid->load("funds", new EntityId($line["fund_id"])) ??
                throw new CorruptHistoryException();
                $original = $this->evidence->recordedEvent(
                    new EntityId($line["fund_event_id"]),
                );
                if (
                    !($original->event instanceof AidFundWasPublished) ||
                    (string) $original->event->aggregateId() !==
                        $line["fund_id"] ||
                    $original->event->playhead() !== $line["fund_version"] ||
                    LedgerSchema::hash(
                        $original->event->payload()["definition"],
                    ) !== LedgerSchema::hash($line["fund"]) ||
                    !$fund["definition"]["active"] ||
                    $fund["definition"]["currency"] !== $d["currency"] ||
                    ($action === "offer" &&
                        $fund["event_id"] !== $line["fund_event_id"])
                ) {
                    throw new ConcurrentModificationException(
                        trans(
                            "The award type changed. Review the package again.",
                        ),
                    );
                }
                $sources[$line["fund_id"]] = $fund["event_id"];
            }
        }
        if (in_array($action, ["disburse", "return"], true)) {
            $book =
            $this->control->book($d["currency"]) ??
            throw new \DomainException(
                trans("Publish accounting controls first."),
            );
            $today = $this->clock
                ->now()
                ->setTimezone(new DateTimeZone($book["definition"]["timezone"]))
                ->format("Y-m-d");
            $accounting = $this->control->accounting($d["currency"], $today);
            $period = $this->control->period($accounting["period_id"]);
            $sources["accounting"] = [
                "book_event_id" => $book["event_id"],
                "period_id" => $period["id"],
                "period_version" => $period["position"],
                "posted_on" => $today,
            ];
        }
        return $sources;
    }

    public function reviewAction(
        EntityId $id,
        int $version,
        string $action,
        string $reason,
        string $mode = "staff",
        ?string $reference = null,
        bool $eligible = false,
    ): array {
        $actor = $this->actor($action, $mode);
        $row =
        $this->aid->records->find("packages", $id) ??
        throw new RecordNotFoundException();
        $scope = $this->scope(new EntityId($row["account_id"]), $mode, $actor);
        $old = $this->aid->load("packages", $id);
        $this->verifyPackageScope($old["definition"], $scope);
        $scope["package_id"] = $id->value;
        if ($old["version"] !== $version) {
            throw new ConcurrentModificationException();
        }
        $d = $old["definition"];
        $d["status"] = match ($action) {
            "accept" => "accepted",
            "decline" => "declined",
            "cancel" => "cancelled",
            "disburse" => "disbursed",
            "return" => "returned",
            default => throw new AccessDeniedException(),
        };
        if (
            $action === 'accept' &&
            $d["deadline"] < $this->utcDate()
        ) {
            throw new ConcurrentModificationException(
                trans("This aid offer deadline has passed."),
            );
        }
        $sources = $this->sources($d, $action);
        if ($action === "disburse") {
            if (!$eligible) {
                throw new \DomainException(
                    trans(
                        "Confirm institutional eligibility and available award funding.",
                    ),
                );
            }
            $d["disbursement"] = [
                "posted_on" => $sources["accounting"]["posted_on"],
                "reference" => trim($reference ?? ""),
                "eligibility_verified" => true,
            ];
        } elseif ($action === "return") {
            $d["return"] = [
                "posted_on" => $sources["accounting"]["posted_on"],
                "event_id" => $old["event_id"],
            ];
        }
        AidSchema::package($d);
        AidLedger::transition($old, ["definition" => $d]);
        $basis = ["sources" => $sources];
        if (in_array($action, ["disburse", "return"], true)) {
            $this->moneyReady($d, $scope, $action);
            $basis["position"] = $scope["account"]->playhead();
            $basis["balance_minor"] = $scope["account"]->balance()->minor;
            $basis["enrollment_count"] = $this->registrations->enrolledCount(
                $scope["student"]->id,
                $scope["account"]->termId(),
            );
        }
        if (in_array($action, ["accept", "decline"], true)) {
            $reason =
            $action === "accept"
            ? "Student accepted the institutional aid package."
            : "Student declined the institutional aid package.";
        }
        return $this->issue(
            $action,
            $id,
            $version,
            $d,
            $reason,
            $actor,
            $mode,
            $basis,
        );
    }

    private function verifyPackageScope(array $d, array $scope): void
    {
        if (
            $d["account_id"] !== (string) $scope["account"]->aggregateId() ||
            $d["student_id"] !== $scope["student"]->id->value ||
            $d["term_id"] !== $scope["account"]->termId()->value ||
            $d["currency"] !== $scope["account"]->balance()->currency
        ) {
            throw new CorruptHistoryException();
        }
    }

    private function moneyReady(array $d, array $scope, string $action): void
    {
        $this->verifyPackageScope($d, $scope);
        if ($action === "disburse") {
            if ($d["total_minor"] > $scope["account"]->balance()->minor) {
                throw new \DomainException(
                    trans(
                        "The package exceeds this term account balance. Offer a revised package.",
                    ),
                );
            }
            \Domain\Payments\ValueObject\CaptureState::assertBudget(
                $scope["account"]->captures(),
                $scope["account"]->balance()->minor - $d["total_minor"],
            );
            if (
                array_any(
                    $d["lines"],
                    static fn(array $line): bool => $line["fund"][
                        "verify_enrollment"
                    ],
                ) &&
                $this->registrations->enrolledCount(
                    $scope["student"]->id,
                    $scope["account"]->termId(),
                ) < 1
            ) {
                throw new \DomainException(
                    trans(
                        "This award requires a current registration in its account term.",
                    ),
                );
            }
        } else {
            foreach ($d["lines"] as $line) {
                $scope["account"]->reversalBalance(
                    AidReceipt::forFund(
                        new EntityId($scope["package_id"]),
                        new EntityId($line["fund_id"]),
                    ),
                    true,
                );
            }
        }
    }

    private function publicDefinition(array $d): array
    {
        $out = array_intersect_key(
            $d,
            array_flip([
                "account_id",
                "title",
                "terms",
                "deadline",
                "available_on",
                "currency",
                "total_minor",
                "status",
            ]),
        );
        $out["lines"] = array_map(
            static fn(array $l): array => [
                "name" => $l["fund"]["name"],
                "minor" => $l["minor"],
            ],
            $d["lines"],
        );
        $out["disbursed_on"] = $d["disbursement"]["posted_on"] ?? null;
        $out["returned_on"] = $d["return"]["posted_on"] ?? null;
        return $out;
    }

    public function packages(
        EntityId $account,
        string $mode = "staff",
        ?EntityId $after = null,
    ): array {
        $actor = $this->actor(mode: $mode);
        $scope = $this->scope($account, $mode, $actor);
        $rows = $this->aid->records->page("packages", $account, $after);
        $items = [];
        foreach ($rows as $row) {
            $r = $this->aid->load("packages", new EntityId($row["id"])) ?? throw new RecordNotFoundException();
            $this->verifyPackageScope($r["definition"], $scope);
            $items[] = [
                "id" => $r["id"],
                "version" => $r["version"],
                "definition" =>
                    $mode === "owner"
                        ? $this->publicDefinition($r["definition"])
                        : $r["definition"],
            ];
        }
        $this->scope($account, $mode, $actor);
        $this->actor(mode: $mode, expected: $actor);
        return [
            ...($mode === "staff" ? ["student_id" => $scope["student"]->id->value] : []),
            "items" => array_slice($items, 0, 20),
            "after" => $after?->value,
            "next_after" => count($rows) > 20 ? $rows[19]["id"] : null,
            "account_id" => $account->value,
            "term_code" => $this->aid->records->termCode(
                $scope["account"]->termId(),
            ),
            "currency" => $scope["account"]->balance()->currency,
        ];
    }

    public function show(EntityId $id, string $mode = "staff"): array
    {
        $actor = $this->actor(mode: $mode);
        $row =
        $this->aid->records->find("packages", $id) ??
        throw new RecordNotFoundException();
        $scope = $this->scope(new EntityId($row["account_id"]), $mode, $actor);
        $r = $this->aid->load("packages", $id);
        $this->verifyPackageScope($r["definition"], $scope);
        $r["history"] = array_map(
            static fn(array $h): array => array_intersect_key(
                $h,
                array_flip(
                    $mode === "owner"
                        ? ["version", "recorded_on"]
                        : ["version", "recorded_on", "actor_id", "reason"],
                ),
            ) + ["status" => $h["definition"]["status"]],
            $this->aid->history($id),
        );
        $r["term_code"] = $this->aid->records->termCode(
            $scope["account"]->termId(),
        );
        $r["balance_minor"] = $scope["account"]->balance()->minor;
        if ($mode === "owner") {
            $r["definition"] = $this->publicDefinition($r["definition"]);
            unset($r["reason"], $r["actor_id"], $r["event_id"]);
        }
        $this->scope(new EntityId($row["account_id"]), $mode, $actor);
        $this->actor(mode: $mode, expected: $actor);
        return $r;
    }

    private static function lineReceipt(EntityId $package, string $event, string $currency, array $line): AidReceipt
    {
        return new AidReceipt([
            'package_id' => $package->value,
            'event_id' => $event,
            'fund_id' => $line['fund_id'],
            'minor' => $line['minor'],
            'currency' => $currency,
            'liability' => $line['fund']['liability'],
        ]);
    }

    public function publicationReceipt(EntityId $operation): ?array
    {
        $actor = $this->actor('funds');
        return $this->transactions->run(function () use ($operation, $actor): ?array {
            $this->roles->lock();
            $this->actor('funds', expected: $actor);
            $events = $this->evidence->operationEvents($operation);
            $stored = $events[0] ?? null;
            if (
                $stored === null || !$stored->event instanceof AidFundWasPublished ||
                $stored->context->actor?->value !== $actor->value
            ) {
                return null;
            }
            $id = new EntityId((string) $stored->event->aggregateId());
            $publication = $this->aid->verified('funds', $id, $stored);
            $history = $this->aid->history($id, 'funds');
            if (
                count($events) !== 1 || $stored->operation?->value !== $operation->value ||
                ($history[$publication['version'] - 1] ?? null) !== $publication ||
                end($history) !== $this->aid->load('funds', $id)
            ) {
                throw new CorruptHistoryException();
            }
            $this->audit->record($actor, 'aid.publication_receipt_read', $id);
            $this->actor('funds', expected: $actor);
            $verified = $this->evidence->operationEvents($operation);
            if (
                $verified === null || count($verified) !== 1 || $verified[0]->hash !== $stored->hash
                || $this->aid->load('funds', $id) !== end($history)
            ) {
                throw new CorruptHistoryException();
            }
            return [
                'id' => $id->value,
                'operation_id' => $operation->value,
                'version' => $publication['version'],
                'definition' => $publication['definition'],
                'recorded_on' => $publication['recorded_on'],
            ];
        });
    }

    public function packageReceipt(
        EntityId $account,
        EntityId $operation,
        string $mode,
        bool $compare = false,
    ): ?array {
        $actor = $this->actor(mode: $mode);
        return $this->transactions->run(function () use ($account, $operation, $mode, $actor, $compare): ?array {
            $scope = $this->scope($account, $mode, $actor);
            $events = $this->evidence->operationEvents($operation);
            $stored = $events[0] ?? null;
            if (
                $stored === null || !$stored->event instanceof AidPackageWasRecorded
                || $stored->context->actor?->value !== $actor->value
            ) {
                return null;
            }
            $id = new EntityId((string) $stored->event->aggregateId());
            $record = $this->aid->verified('packages', $id, $stored);
            $d = $record['definition'];
            if ($d['account_id'] !== $account->value) {
                return null;
            }
            $action = match ($d['status']) {
                'offered' => 'offer',
                'accepted' => 'accept',
                'declined' => 'decline',
                'cancelled' => 'cancel',
                'disbursed' => 'disburse',
                'returned' => 'return',
                default => throw new CorruptHistoryException(),
            };
            if (($mode === 'owner') !== in_array($action, ['accept', 'decline'], true)) {
                return null;
            }
            $this->actor($action, $mode, $actor);
            $this->verifyPackageScope($d, $scope);
            $this->audit->record($actor, 'aid.package_receipt_read', $id);
            $scope = $this->scope($account, $mode, $actor);
            $this->verifyPackageScope($d, $scope);
            $this->actor($action, $mode, $actor);
            $verifiedEvents = $this->evidence->operationEvents($operation);
            $latest = $this->aid->load('packages', $id) ?? throw new CorruptHistoryException();
            $history = $this->aid->history($id);
            $this->verifyPackageScope($latest['definition'], $scope);
            if (
                $verifiedEvents === null || count($verifiedEvents) !== 1 || $verifiedEvents[0]->hash !== $stored->hash
                || $stored->operation?->value !== $operation->value
                || ($history[$record['version'] - 1] ?? null) !== $record || end($history) !== $latest
            ) {
                throw new CorruptHistoryException();
            }
            if (in_array($action, ['disburse', 'return'], true)) {
                $returned = $latest['definition']['status'] === 'returned';
                $paymentId = $returned ? $latest['definition']['return']['event_id'] : $latest['event_id'];
                $returnId = $returned ? new EntityId($latest['event_id']) : null;
                foreach ($d['lines'] as $line) {
                    $receipt = self::lineReceipt($id, $paymentId, $d['currency'], $line);
                    $source = $receipt->accountSource();
                    if (!$scope['account']->matchesSource($receipt->operation(), $source, $returnId)) {
                        throw new CorruptHistoryException();
                    }
                }
            }
            $result = [
                'id' => $id->value,
                'operation_id' => $operation->value,
                'account_id' => $account->value,
                'version' => $record['version'],
                'recorded_on' => $record['recorded_on'],
                'status' => $d['status'],
                'title' => $d['title'],
                'total_minor' => $d['total_minor'],
                'currency' => $d['currency'],
                ...($mode === 'staff' ? ['student_id' => $d['student_id']] : []),
            ];
            if ($compare) {
                $result['current'] = [
                    'id' => $id->value, 'account_id' => $account->value,
                    'status' => $latest['definition']['status'], 'version' => $latest['version'],
                    'recorded_on' => $latest['recorded_on'],
                ];
            }
            return $result;
        });
    }

    public function confirm(
        #[\SensitiveParameter] string $token,
        string $mode = "staff",
    ): array {
        return $this->confirming($token, $mode, false);
    }

    /**
     * Reads back a confirmed aid review under the confirmation's own checks; records nothing.
     *
     * @throws RecordNotFoundException When the reviewed operation was never confirmed.
     */
    public function confirmed(
        #[\SensitiveParameter] string $token,
        string $mode = "staff",
    ): array {
        return $this->confirming($token, $mode, true);
    }

    private function confirming(
        #[\SensitiveParameter] string $token,
        string $mode,
        bool $replay,
    ): array {
        try {
            if (strlen($token) > 131072) {
                throw new \InvalidArgumentException();
            }
            $p = json_decode(
                $this->cipher->open($token),
                true,
                24,
                JSON_THROW_ON_ERROR,
            );
            if (
                $p["purpose"] !== "institutional.aid" ||
                $p["mode"] !== $mode ||
                !is_int($p["version"]) ||
                !is_int($p["issued"])
            ) {
                throw new \InvalidArgumentException();
            }
        } catch (\Throwable) {
            throw new AccessDeniedException();
        }
        $actor = $this->actor($p["action"], $mode, new EntityId($p["actor"]));
        $d = $p["definition"];
        $id = new EntityId($p["id"]);
        $operation = new EntityId($p["operation"]);
        // Resolve person/student before taking queue/financial rows; authoritative scope is rechecked after locks.
        $pre =
        $p["action"] === "funds"
        ? null
        : $this->scope(new EntityId($d["account_id"]), $mode, $actor);
        return $this->transactions->run(function () use (
            $p,
            $d,
            $id,
            $operation,
            $actor,
            $mode,
            $pre,
            $replay,
        ): array {
            $this->roles->lock();
            if ($pre !== null) {
                $this->registrations->lockPerson($pre["student"]->personId);
                $this->registrations->lockStudent($pre["student"]->id);
            }
            $this->control->records->lock();
            $scope =
                $pre === null
                    ? null
                    : $this->scope(
                        new EntityId($d["account_id"]),
                        $mode,
                        $actor,
                    );
            if (
                $scope !== null &&
                $scope["person"]->id->value !== $pre["person"]->id->value
            ) {
                throw new ConcurrentModificationException();
            }
            $kind = $p["action"] === "funds" ? "funds" : "packages";
            $prior = $this->evidence->operationEvents($operation);
            if ($prior !== null) {
                $stored = $prior[0];
                $payload = $stored->event->payload();
                $eventClass =
                    $kind === "funds"
                        ? AidFundWasPublished::class
                        : AidPackageWasRecorded::class;
                if (
                    !($stored->event instanceof $eventClass) ||
                    (string) $stored->event->aggregateId() !== $id->value ||
                    $stored->context->actor?->value !== $actor->value ||
                    $stored->context->reason !== $p["reason"] ||
                    $payload["operation_id"] !== $operation->value ||
                    LedgerSchema::hash($payload["definition"]) !==
                        LedgerSchema::hash($d)
                ) {
                    throw new CorruptHistoryException();
                }
                $this->aid->load($kind, $id);
                $this->actor($p["action"], $mode, $actor);
                return [
                    "id" => $id->value,
                    "version" => $stored->event->playhead(),
                    "event_id" => (string) $stored->event->eventId(),
                ];
            }
            if ($replay) {
                throw new RecordNotFoundException(trans("Aid confirmation not found."));
            }
            $age = $this->clock->now()->getTimestamp() - $p["issued"];
            if ($age < 0 || $age >= 1200) {
                throw new ConcurrentModificationException(
                    trans(
                        "This aid review expired. Review the current record again.",
                    ),
                );
            }
            $old = $this->aid->load($kind, $id);
            if (($old["version"] ?? 0) !== $p["version"]) {
                throw new ConcurrentModificationException();
            }
            if ($kind === "funds") {
                AidSchema::fund($d);
                $a = $this->control->records->account($d["liability"]["id"]);
                if (
                    $a["kind"] !== "liability" ||
                    $a["currency"] !== $d["currency"] ||
                    array_intersect_key(
                        $a,
                        array_flip(["id", "code", "title"]),
                    ) !== $d["liability"] ||
                    ($old !== null &&
                        $old["definition"]["currency"] !== $d["currency"]) ||
                    $p["version"] >= 64
                ) {
                    throw new ConcurrentModificationException();
                }
            } else {
                AidSchema::package($d);
                AidLedger::transition($old, ["definition" => $d]);
                if (
                    $d["student_id"] !== $scope["student"]->id->value ||
                    $d["term_id"] !== $scope["account"]->termId()->value ||
                    $d["currency"] !== $scope["account"]->balance()->currency
                ) {
                    throw new CorruptHistoryException();
                }
                if (
                    in_array(
                        $p["action"],
                        ["offer", "accept"],
                        true,
                    ) &&
                    $d["deadline"] < $this->utcDate()
                ) {
                    throw new ConcurrentModificationException(
                        trans("This aid offer deadline has passed."),
                    );
                }
                $sources = $this->sources($d, $p["action"]);
                $expectedSources =
                    $p["action"] === "offer"
                        ? $p["basis"]
                        : $p["basis"]["sources"];
                if (
                    LedgerSchema::hash($sources) !==
                    LedgerSchema::hash($expectedSources)
                ) {
                    throw new ConcurrentModificationException();
                }
                if (in_array($p["action"], ["disburse", "return"], true)) {
                    $scope["package_id"] = $id->value;
                    $this->moneyReady($d, $scope, $p["action"]);
                    if (
                        $scope["account"]->playhead() !==
                            $p["basis"]["position"] ||
                        $scope["account"]->balance()->minor !==
                            $p["basis"]["balance_minor"] ||
                        $this->registrations->enrolledCount(
                            $scope["student"]->id,
                            $scope["account"]->termId(),
                        ) !== $p["basis"]["enrollment_count"]
                    ) {
                        throw new ConcurrentModificationException();
                    }
                }
            }
            $this->actor($p["action"], $mode, $actor);
            $context = $this->commands->context(
                $actor,
                $operation,
                $p["reason"],
            );
            $saved = $this->aid->record(
                $kind,
                $id,
                $d,
                $p["version"],
                $context,
            );
            if (in_array($p["action"], ["disburse", "return"], true)) {
                foreach ($d["lines"] as $line) {
                    $receipt = self::lineReceipt($id, $saved['event_id'], $d['currency'], $line);
                    if ($p["action"] === "disburse") {
                        $scope["account"]->post(
                            $receipt->operation(),
                            EntryType::Payment,
                            new Money($line["minor"], $d["currency"]),
                            $actor,
                            source: $receipt->accountSource(),
                        );
                    } else {
                        $scope["account"]->reverse(
                            $receipt->operation(),
                            $actor,
                            sourceReturn: new EntityId($saved["event_id"]),
                        );
                    }
                }
                $this->accounts->save($scope["account"], $context);
                // Each new balanced journal advances the same period's protected movement checkpoint.
                $sources["accounting"]["period_version"] += count($d["lines"]);
            }
            $this->audit->record($actor, "aid." . $p["action"], $id);
            $this->actor($p["action"], $mode, $actor);
            $final = $this->aid->load($kind, $id);
            if (
                $final["event_id"] !== $saved["event_id"] ||
                LedgerSchema::hash($final["definition"]) !==
                    LedgerSchema::hash($d)
            ) {
                throw new ConcurrentModificationException();
            }
            if ($kind === "funds") {
                $a = $this->control->records->account($d["liability"]["id"]);
                if (
                    $a["kind"] !== "liability" ||
                    $a["currency"] !== $d["currency"] ||
                    array_intersect_key(
                        $a,
                        array_flip(["id", "code", "title"]),
                    ) !== $d["liability"]
                ) {
                    throw new ConcurrentModificationException();
                }
            } else {
                $finalScope = $this->scope(
                    new EntityId($d["account_id"]),
                    $mode,
                    $actor,
                );
                if (
                    $finalScope["account"]->playhead() !==
                        $scope["account"]->playhead() ||
                    $finalScope["account"]->balance()->minor !==
                        $scope["account"]->balance()->minor ||
                    $finalScope["person"]->id->value !==
                        $scope["person"]->id->value ||
                    LedgerSchema::hash($this->sources($d, $p["action"])) !==
                        LedgerSchema::hash($sources)
                ) {
                    throw new ConcurrentModificationException();
                }
                if (
                    in_array($p["action"], ["disburse", "return"], true) &&
                    $this->registrations->enrolledCount(
                        $scope["student"]->id,
                        $scope["account"]->termId(),
                    ) !== $p["basis"]["enrollment_count"]
                ) {
                    throw new ConcurrentModificationException();
                }
            }
            $this->actor($p["action"], $mode, $actor);
            return $saved;
        });
    }
}
