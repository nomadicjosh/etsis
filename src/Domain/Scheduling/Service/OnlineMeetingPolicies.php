<?php

declare(strict_types=1);

namespace Domain\Scheduling\Service;

use Domain\Access\Repository\AccessRepository;
use Domain\Audit\Repository\ActorDirectory;
use Domain\Audit\Repository\AuditTrail;
use Domain\Scheduling\Repository\OnlineMeetingRepository;
use Domain\Shared\Exception\AccessDeniedException;
use Domain\Shared\Exception\ConcurrentModificationException;
use Domain\Shared\Persistence\UnitOfWork;
use Domain\Shared\Service\Clock;
use Domain\Shared\ValueObject\EntityId;
use InvalidArgumentException;

use function Codefy\Framework\Helpers\trans;

final readonly class OnlineMeetingPolicies
{
    public function __construct(
        private OnlineMeetingRepository $repository,
        private OnlineMeetingData $data,
        private OnlineMeetingConnections $connections,
        private OnlineMeetingHosts $hosts,
        private OnlineMeetingSource $source,
        private AccessRepository $permissions,
        private UnitOfWork $transactions,
        private AuditTrail $audit,
        private ActorDirectory $actors,
        private Clock $clock,
    ) {
    }
    public function view(EntityId $section, ?EntityId $after = null): array
    {
        $actor = $this->connections->authorize();
        $source = $this->source->current($section);
        $row = $this->repository->policy($section);
        $policy = $row === null ? null : $this->data->open($row);
        $rows = $this->repository->page($section, $after);
        $names = $this->actors->names([
            new EntityId($source["faculty_user_id"]),
        ]);
        $items = array_map($this->describe(...), array_slice($rows, 0, 20));
        if ($this->connections->authorize()->value !== $actor->value) {
            throw new AccessDeniedException();
        }
        return [
            "section" => $source,
            "faculty_hosts" => $this->hosts->available(
                new EntityId($source["faculty_user_id"]),
            ),
            "faculty_name" => $names[$source["faculty_user_id"]] ?? "",
            "version" => (int) ($row["version"] ?? 0),
            "policy" => $policy,
            "items" => $items,
            "next_after" => count($rows) > 20 ? $rows[19]["id"] : null,
        ];
    }
    public function describe(array $row): array
    {
        $d = $this->data->open($row);
        $attempt =
        $d["attempts"] === []
        ? null
        : $d["attempts"][array_key_last($d["attempts"])];
        return [
            "id" => $row["id"],
            "version" => (int) $row["version"],
            "booking_id" => $row["booking_id"],
            "connection_id" => $row["connection_id"],
            "host_label" => $d["binding"]["host"]["label"],
            "occurrence_id" => $row["occurrence_id"],
            "section_id" => $row["section_id"],
            "state" => $row["state"],
            "desired" => $row["desired"],
            "starts_at" => $d["source"]["starts_at"],
            "ends_at" => $d["source"]["ends_at"],
            "failure" => $d["failure"],
            "reference" => $d["remote"]["id"] ?? null,
            "topic" => "Class session " . $row["id"],
            "can_retry" =>
                in_array($row["state"], ["failed", "blocked"], true) &&
                $row["desired"] === "active" &&
                $d["remote"] === null &&
                count($d["attempts"]) < 8,
            "can_resolve" => in_array(
                $row["state"],
                ["uncertain", "failed", "blocked", "provisioning", "ready"],
                true,
            ),
            "expected_reference" => $attempt["reference"] ?? null,
        ];
    }
    public function review(
        EntityId $section,
        int $version,
        bool $enabled,
        ?EntityId $connection,
        string $reason,
    ): array {
        $actor = $this->connections->authorize();
        $source = $this->source->current($section);
        $r = $this->repository->policy($section);
        if (
            (int) ($r["version"] ?? 0) !== $version ||
            trim($reason) === "" ||
            mb_strlen($reason) > 500 ||
            !mb_check_encoding($reason, "UTF-8") ||
            preg_match('/[\x00-\x1f\x7f]/', $reason)
        ) {
            throw new ConcurrentModificationException();
        }
        if ($connection === null) {
            throw new InvalidArgumentException(
                trans("Select an online meeting connection."),
            );
        }
        [$c, $configuration] = $this->connections->private($connection);
        if ($enabled && !$configuration["enabled"]) {
            throw new InvalidArgumentException(
                trans(
                    "Enable this connection before using it for new meetings.",
                ),
            );
        }
        $previous = $r === null ? null : $this->data->open($r);
        $binding =
        !$enabled &&
        $previous !== null &&
        $previous["connection_id"] === $connection->value
        ? array_intersect_key(
            $previous,
            array_flip(["host", "person_id", "host_link_id"]),
        )
        : $this->hosts->binding(
            new EntityId($source["faculty_user_id"]),
            $connection,
        );
        $qualified = $binding["host"];
        $proposal =
        [
                "enabled" => $enabled,
                "connection_id" => $connection->value,
                "faculty_user_id" => $source["faculty_user_id"],
                "reason" => trim($reason),
            ] + $binding;
        $proof = [
            "kind" => "meeting_policy",
            "section_id" => $section->value,
            "version" => $version,
            "actor" => $actor->value,
            "operation" => EntityId::generate()->value,
            "source" => OnlineMeetingSource::fingerprint($source),
            "proposal" => $proposal,
            "created_at" => $this->clock->now()->getTimestamp(),
        ];
        if ($this->connections->authorize()->value !== $actor->value) {
            throw new AccessDeniedException();
        }
        return [
            "host" => $qualified["label"],
            "connection" => $configuration["label"],
            "enabled" => $enabled,
            "reason" => $proposal["reason"],
            "review_token" => $this->data->proof($proof),
        ];
    }
    public function commit(
        EntityId $section,
        #[\SensitiveParameter] string $token,
    ): array {
        $actor = $this->connections->authorize();
        $p = $this->data->unseal($token);
        if (
            ($p["kind"] ?? null) !== "meeting_policy" ||
            ($p["section_id"] ?? null) !== $section->value ||
            ($p["actor"] ?? null) !== $actor->value ||
            !is_int($p["created_at"] ?? null)
        ) {
            throw new AccessDeniedException();
        }
        return $this->transactions->run(function () use (
            $p,
            $section,
            $actor,
        ): array {
            $this->permissions->lock();
            $source = $this->source->current($section, true);
            $row = $this->repository->policy($section);
            if (($row["operation_id"] ?? null) === $p["operation"]) {
                return ["saved" => true];
            }
            $age = $this->clock->now()->getTimestamp() - $p["created_at"];
            if (
                $age < 0 ||
                $age >= 1200 ||
                (int) ($row["version"] ?? 0) !== $p["version"] ||
                OnlineMeetingSource::fingerprint($source) !== $p["source"]
            ) {
                throw new ConcurrentModificationException();
            }
            [, $c] = $this->connections->private(
                new EntityId($p["proposal"]["connection_id"]),
                true,
            );
            if (
                $c["account_hash"] !== $p["proposal"]["host"]["account_hash"] ||
                ($p["proposal"]["enabled"] && !$c["enabled"])
            ) {
                throw new ConcurrentModificationException();
            }
            if (
                $p["proposal"]["enabled"] &&
                !$this->hosts->matches(
                    new EntityId($source["faculty_user_id"]),
                    new EntityId($p["proposal"]["connection_id"]),
                    $p["proposal"],
                )
            ) {
                throw new ConcurrentModificationException();
            }
            $next = [
                "section_id" => $section->value,
                "version" => $p["version"] + 1,
                "operation_id" => $p["operation"],
                "actor_id" => $actor->value,
                "updated_at" => $this->clock
                    ->now()
                    ->setTimezone(new \DateTimeZone("UTC"))
                    ->format("Y-m-d\TH:i:s.u\Z"),
            ];
            $next["protected_data"] = $this->data->seal($next, $p["proposal"]);
            $this->repository->savePolicy($next, $p["version"]);
            $this->audit->record($actor, "meeting.policy_saved", $section);
            if ($this->connections->authorize()->value !== $actor->value) {
                throw new AccessDeniedException();
            }
            return ["saved" => true];
        });
    }
}
