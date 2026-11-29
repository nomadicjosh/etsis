<?php

declare(strict_types=1);

namespace Infrastructure\Persistence\Repository;

use Domain\Scheduling\Repository\OnlineMeetingRepository;
use Domain\Shared\Exception\ConcurrentModificationException;
use Domain\Shared\ValueObject\EntityId;
use Infrastructure\Persistence\SqlRecords;

use function Codefy\Framework\Helpers\trans;

final readonly class SqlOnlineMeetingRepository implements OnlineMeetingRepository
{
    public function __construct(private SqlRecords $sql)
    {
    }
    public function host(EntityId $person, EntityId $connection): ?array
    {
        return $this->sql->rows(
            "sis_meeting_hosts",
            [
                "person_id" => $person->value,
                "connection_id" => $connection->value,
            ],
            1,
        )[0] ?? null;
    }
    public function hostLinks(EntityId $person): array
    {
        $rows = $this->sql->rows(
            "sis_meeting_hosts",
            ["person_id" => $person->value],
            9,
        );
        if (count($rows) > 8) {
            throw new \RuntimeException(
                trans("Review the instructor meeting host inventory."),
            );
        }
        return $rows;
    }
    public function saveHost(array $row, int $expected): void
    {
        try {
            if ($expected === 0) {
                $this->sql->insert("sis_meeting_hosts", $row);
            } elseif (
                $this->sql->update("sis_meeting_hosts", $row, [
                    "id" => $row["id"],
                    "version" => $expected,
                ]) !== 1
            ) {
                throw new ConcurrentModificationException();
            }
        } catch (\PDOException $error) {
            if (
                in_array((string) $error->getCode(), ["23000", "23505"], true)
            ) {
                throw new \InvalidArgumentException(
                    trans(
                        "This provider host is already linked. Reuse its connection or disable the earlier link first.",
                    ),
                );
            }
            throw $error;
        }
    }
    public function connections(): array
    {
        $q = $this->sql->quote(...);
        $r = $this->sql->fetch(
            "SELECT * FROM " .
                $q("sis_meeting_connections") .
                " ORDER BY " .
                $q("id"),
            [],
            9,
        );
        if (count($r) > 8) {
            throw new \RuntimeException(
                "Review the online meeting connection inventory.",
            );
        }
        return $r;
    }
    public function connection(EntityId $id, bool $lock = false): ?array
    {
        if ($lock) {
            $this->sql->lock("sis_meeting_connections", $id->value, "version");
        }
        return $this->sql->rows(
            "sis_meeting_connections",
            ["id" => $id->value],
            1,
        )[0] ?? null;
    }
    public function referenced(EntityId $connection): bool
    {
        if ($this->sql->rows('sis_online_meetings', ['connection_id' => $connection->value], 1) !== []) {
            return true;
        }
        return $this->sql->rows('sis_meeting_hosts', ['connection_id' => $connection->value], 1) !== [];
    }
    public function saveConnection(array $row, int $expected): void
    {
        if ($expected === 0) {
            if (count($this->connections()) >= 8) {
                throw new \RuntimeException(
                    "Use at most eight online meeting connections.",
                );
            }
            $this->sql->insert("sis_meeting_connections", $row);
        } elseif (
            $this->sql->update("sis_meeting_connections", $row, [
                "id" => $row["id"],
                "version" => $expected,
            ]) !== 1
        ) {
            throw new ConcurrentModificationException();
        }
    }
    public function lockSection(EntityId $section): void
    {
        $this->sql->lock("sis_sections", $section->value, "capacity");
    }
    public function policy(EntityId $section): ?array
    {
        return $this->sql->rows(
            "sis_meeting_policies",
            ["section_id" => $section->value],
            1,
        )[0] ?? null;
    }
    public function savePolicy(array $policy, int $expected): void
    {
        if ($expected === 0) {
            if ($this->policy(new EntityId($policy["section_id"])) !== null) {
                throw new ConcurrentModificationException();
            }
            $this->sql->insert("sis_meeting_policies", $policy);
        } elseif (
            $this->sql->update("sis_meeting_policies", $policy, [
                "section_id" => $policy["section_id"],
                "version" => $expected,
            ]) !== 1
        ) {
            throw new ConcurrentModificationException();
        }
    }
    public function lock(EntityId $id): void
    {
        $this->sql->lock("sis_online_meetings", $id->value, "version");
    }
    public function find(EntityId $id): ?array
    {
        return $this->sql->rows(
            "sis_online_meetings",
            ["id" => $id->value],
            1,
        )[0] ?? null;
    }
    public function occurrence(EntityId $id): ?array
    {
        return $this->sql->rows(
            "sis_online_meetings",
            ["occurrence_id" => $id->value],
            1,
        )[0] ?? null;
    }
    public function add(array $row): void
    {
        $this->sql->insert("sis_online_meetings", $row);
    }
    public function save(array $row, int $expected): void
    {
        if (
            $this->sql->update("sis_online_meetings", $row, [
                "id" => $row["id"],
                "version" => $expected,
            ]) !== 1
        ) {
            throw new ConcurrentModificationException();
        }
    }
    public function booking(EntityId $booking): array
    {
        $rows = $this->sql->rows(
            "sis_online_meetings",
            ["booking_id" => $booking->value],
            367,
        );
        if (count($rows) > 366) {
            throw new \RuntimeException(
                "The booking meeting inventory exceeds its bound.",
            );
        }
        return $rows;
    }
    public function page(EntityId $section, ?EntityId $after = null): array
    {
        $q = $this->sql->quote(...);
        return $this->sql->fetch(
            "SELECT * FROM " .
                $q("sis_online_meetings") .
                " WHERE " .
                $q("section_id") .
                " = ?" .
                ($after === null ? "" : " AND " . $q("id") . " > ?") .
                " ORDER BY " .
                $q("id"),
            $after === null
                ? [$section->value]
                : [$section->value, $after->value],
            21,
        );
    }
    public function candidates(string $now): array
    {
        $q = $this->sql->quote(...);
        return $this->sql->fetch(
            "SELECT * FROM " .
                $q("sis_online_meetings") .
                " WHERE " .
                $q("next_at") .
                " <= ? AND " .
                $q("state") .
                " IN ('pending','checking','creating','provisioning','ready','failed','deleting')" .
                " ORDER BY " .
                $q("next_at") .
                ", " .
                $q("id"),
            [$now],
            3,
        );
    }
    public function markers(array $occurrences): array
    {
        if (count($occurrences) > 500) {
            throw new \InvalidArgumentException(
                "Use a bounded timetable meeting inventory.",
            );
        }
        if ($occurrences === []) {
            return [];
        }
        $q = $this->sql->quote(...);
        return array_column(
            $this->sql->fetch(
                "SELECT " .
                    $q("occurrence_id") .
                    " FROM " .
                    $q("sis_online_meetings") .
                    " WHERE " .
                    $q("occurrence_id") .
                    " IN (" .
                    implode(",", array_fill(0, count($occurrences), "?")) .
                    ")",
                $occurrences,
                500,
            ),
            "occurrence_id",
        );
    }
}
