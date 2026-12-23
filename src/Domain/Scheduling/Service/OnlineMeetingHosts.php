<?php

declare(strict_types=1);

namespace Domain\Scheduling\Service;

use Domain\Scheduling\Exception\OnlineMeetingException;
use DateTimeZone;
use Domain\Access\Repository\AccessRepository;
use Domain\Admissions\Repository\AdmissionsRepository;
use Domain\Audit\Repository\AuditTrail;
use Domain\Person\Person;
use Domain\Person\Repository\PersonAccountRepository;
use Domain\Person\Repository\PersonProfileRepository;
use Domain\Scheduling\Repository\OnlineMeetingRepository;
use Domain\Shared\Exception\AccessDeniedException;
use Domain\Shared\Exception\ConcurrentModificationException;
use Domain\Shared\Persistence\UnitOfWork;
use Domain\Shared\Security\StudentAccess;
use Domain\Shared\Service\Clock;
use Domain\Shared\ValueObject\EntityId;
use InvalidArgumentException;

use function Codefy\Framework\Helpers\trans;

/** Provider identity belongs to the canonical person; sections reuse their retained instructor's link. */
final readonly class OnlineMeetingHosts
{
    public function __construct(
        private OnlineMeetingRepository $repository,
        private OnlineMeetingData $data,
        private OnlineMeetingConnections $connections,
        private AdmissionsRepository $people,
        private PersonAccountRepository $accounts,
        private PersonProfileRepository $profiles,
        private AccessRepository $permissions,
        private StudentAccess $access,
        private UnitOfWork $transactions,
        private AuditTrail $audit,
        private Clock $clock,
    ) {
    }
    private function authorize(): EntityId
    {
        $actor = $this->connections->authorize();
        if (
            $this->access->requirePermission("sis:person:manage")->value !==
                $actor->value ||
            !$this->permissions->allows($actor->value, "sis:person:manage")
        ) {
            throw new AccessDeniedException();
        }
        return $actor;
    }
    public function person(EntityId $user): Person
    {
        $person =
        $this->accounts->findByUser($user) ??
        throw new OnlineMeetingException("host");
        if ($person->ownerUserId?->value !== $user->value) {
            throw new OnlineMeetingException("host");
        }
        return $person;
    }
    public function available(EntityId $user): array
    {
        $person = $this->person($user);
        $items = [];
        foreach ($this->repository->hostLinks($person->id) as $r) {
            $d = $this->data->open($r);
            if ($d["enabled"] && $d["user_id"] === $user->value) {
                $items[] = $this->describe($r);
            }
        }
        foreach ($this->repository->connections() as $connection) {
            if ($connection["provider"] === "bbb") {
                $d = $this->data->open($connection);
                $items[] = [
                    "connection_id" => $connection["id"],
                    "mode" => "sis",
                    "enabled" => $d["enabled"],
                    "host" => hash("sha256", "etsis-host:" . $user->value),
                    "host_label" =>
                        $person->givenName . " " . $person->familyName,
                ];
            }
        }
        return ["person_id" => $person->id->value, "items" => $items];
    }
    public function binding(EntityId $user, EntityId $connection): array
    {
        $person = $this->person($user);
        [$connectionRow, $configuration] = $this->connections->private(
            $connection,
        );
        if ($connectionRow["provider"] === "bbb") {
            return [
                "host" => [
                    "id" => hash("sha256", "etsis-host:" . $user->value),
                    "label" => $person->givenName . " " . $person->familyName,
                    "account_hash" => $configuration["account_hash"],
                ],
                "person_id" => $person->id->value,
                "host_link_id" => null,
            ];
        }
        $r =
        $this->repository->host($person->id, $connection) ??
        throw new OnlineMeetingException("host");
        $d = $this->data->open($r);
        if (!$d["enabled"] || $d["user_id"] !== $user->value) {
            throw new OnlineMeetingException("host");
        }
        return [
            "host" => $d["host"],
            "person_id" => $person->id->value,
            "host_link_id" => $r["id"],
        ];
    }
    public function matches(
        EntityId $user,
        EntityId $connection,
        array $binding,
    ): bool {
        $current = $this->binding($user, $connection);
        return $current["person_id"] === $binding["person_id"] &&
        $current["host_link_id"] === $binding["host_link_id"] &&
        $current["host"]["id"] === $binding["host"]["id"] &&
        $current["host"]["account_hash"] ===
        $binding["host"]["account_hash"];
    }
    private function describe(array $r): array
    {
        $d = $this->data->open($r);
        return [
            "id" => $r["id"],
            "connection_id" => $r["connection_id"],
            "version" => (int) $r["version"],
            "enabled" => $d["enabled"],
            "host" => $d["host"]["id"],
            "host_label" => $d["host"]["label"],
        ];
    }
    public function view(EntityId $id): array
    {
        $actor = $this->authorize();
        $person = $this->people->person($id);
        $items = array_map(
            $this->describe(...),
            $this->repository->hostLinks($id),
        );
        if ($this->authorize()->value !== $actor->value) {
            throw new AccessDeniedException();
        }
        return [
            "person_id" => $id->value,
            "name" => $person->givenName . " " . $person->familyName,
            "linked_account" => $person->ownerUserId !== null,
            "items" => $items,
        ];
    }
    public function review(
        EntityId $id,
        EntityId $connection,
        int $version,
        string $host,
        bool $enabled,
        string $reason,
    ): array {
        $actor = $this->authorize();
        $person = $this->people->person($id);
        if (
            $person->ownerUserId === null ||
            trim($reason) === "" ||
            mb_strlen($reason) > 500 ||
            !mb_check_encoding($reason, "UTF-8") ||
            preg_match('/[\x00-\x1f\x7f]/', $reason)
        ) {
            throw new InvalidArgumentException(
                trans(
                    "Use a linked person account and a reason for this host link.",
                ),
            );
        }
        $row = $this->repository->host($id, $connection);
        if ((int) ($row["version"] ?? 0) !== $version) {
            throw new ConcurrentModificationException();
        }
        [$connectionRow, $c] = $this->connections->private($connection);
        if ($connectionRow["provider"] === "bbb") {
            throw new InvalidArgumentException(
                trans(
                    "BigBlueButton uses the assigned instructor's SIS identity.",
                ),
            );
        }
        $old = $row === null ? null : $this->data->open($row);
        $qualified =
        !$enabled && $old !== null
        ? $old["host"]
        : $this->connections
                    ->gateway($connection, $c["account_hash"], false)
                    ->host($host);
        $p = [
            "kind" => "meeting_host",
            "person" => $id->value,
            "user" => $person->ownerUserId->value,
            "connection" => $connection->value,
            "version" => $version,
            "actor" => $actor->value,
            "operation" => EntityId::generate()->value,
            "host" => $qualified,
            "enabled" => $enabled,
            "reason" => trim($reason),
            "created_at" => $this->clock->now()->getTimestamp(),
        ];
        if (
            $this->authorize()->value !== $actor->value ||
            $this->people->person($id)->ownerUserId?->value !== $p["user"]
        ) {
            throw new ConcurrentModificationException();
        }
        return [
            "host" => $qualified["label"],
            "connection" => $c["label"],
            "enabled" => $enabled,
            "reason" => trim($reason),
            "review_token" => $this->data->proof($p),
        ];
    }
    public function commit(
        EntityId $id,
        #[\SensitiveParameter] string $token,
    ): array {
        $actor = $this->authorize();
        $p = $this->data->unseal($token);
        if (
            ($p["kind"] ?? null) !== "meeting_host" ||
            ($p["person"] ?? null) !== $id->value ||
            ($p["actor"] ?? null) !== $actor->value ||
            !is_int($p["created_at"] ?? null)
        ) {
            throw new AccessDeniedException();
        }
        return $this->transactions->run(function () use (
            $p,
            $id,
            $actor,
        ): array {
            $this->permissions->lock();
            $this->profiles->lock($id);
            $person = $this->people->person($id);
            $row = $this->repository->host($id, new EntityId($p["connection"]));
            if ($row !== null && $row["operation_id"] === $p["operation"]) {
                return ["saved" => true];
            }
            $age = $this->clock->now()->getTimestamp() - $p["created_at"];
            if (
                $age < 0 ||
                $age >= 1200 ||
                $person->ownerUserId?->value !== $p["user"] ||
                (int) ($row["version"] ?? 0) !== $p["version"]
            ) {
                throw new ConcurrentModificationException();
            }
            [$c, $configuration] = $this->connections->private(
                new EntityId($p["connection"]),
                true,
            );
            if (
                $p["enabled"] &&
                $configuration["account_hash"] !== $p["host"]["account_hash"]
            ) {
                throw new ConcurrentModificationException();
            }
            $next = [
                "id" => $row["id"] ?? EntityId::generate()->value,
                "person_id" => $id->value,
                "connection_id" => $p["connection"],
                "version" => $p["version"] + 1,
                "actor_id" => $actor->value,
                "operation_id" => $p["operation"],
                "updated_at" => $this->clock
                    ->now()
                    ->setTimezone(new DateTimeZone("UTC"))
                    ->format("Y-m-d\TH:i:s.u\Z"),
            ];
            $next["host_key"] = hash(
                "sha256",
                $p["enabled"]
                    ? $c["provider"] . ":" . $p["host"]["id"]
                    : "disabled:" . $next["id"],
            );
            $next["protected_data"] = $this->data->seal($next, [
                "enabled" => $p["enabled"],
                "user_id" => $p["user"],
                "host" => $p["host"],
                "reason" => $p["reason"],
            ]);
            $this->repository->saveHost($next, $p["version"]);
            $this->audit->record($actor, "meeting.host_linked", $id);
            if ($this->authorize()->value !== $actor->value) {
                throw new AccessDeniedException();
            }
            return ["saved" => true];
        });
    }
}
