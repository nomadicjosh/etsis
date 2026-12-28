<?php

declare(strict_types=1);

namespace Infrastructure\Persistence\Waitlist;

use Domain\Communications\Service\MessageCipher;
use Domain\Registration\Waitlist\WaitlistPolicy;
use Domain\Registration\Waitlist\WaitlistRepository;
use Domain\Shared\EventSourcing\CorruptHistoryException;
use Domain\Shared\Exception\ConcurrentModificationException;
use Domain\Shared\ValueObject\EntityId;
use Infrastructure\Persistence\SqlRecords;

final readonly class SqlWaitlistRepository implements WaitlistRepository
{
    public function __construct(private SqlRecords $sql, private MessageCipher $cipher)
    {
    }
    public function entry(EntityId $entry): ?array
    {
        $row = $this->sql->one('sis_waitlist_entries', ['id' => $entry->value]);
        return $row === null ? null : $this->row($row);
    }
    public function ownedEntry(EntityId $entry, EntityId $student, EntityId $person): ?array
    {
        $row = $this->sql->one('sis_waitlist_entries', [
            'id' => $entry->value,
            'student_id' => $student->value,
            'person_id' => $person->value,
        ]);
        return $row === null ? null : $this->row($row);
    }
    public function completedForEnrollment(
        EntityId $enrollment,
        EntityId $section,
        EntityId $student,
        EntityId $person,
    ): ?array {
        $rows = $this->sql->rows('sis_waitlist_entries', [
            'student_id' => $student->value,
            'person_id' => $person->value,
            'section_id' => $section->value,
            'status' => 'registered',
            'enrollment_id' => $enrollment->value,
        ], 2);
        if (count($rows) > 1) {
            throw new CorruptHistoryException();
        }
        return $rows === [] ? null : $this->row($rows[0]);
    }

    public function current(EntityId $section): ?array
    {
        $row = $this->sql->current("sis_waitlist_state", $section->value, "section_id");
        return $this->decodeState($row);
    }

    /** Read-only variant for inspection, including inside read-only transactions. */
    public function observe(EntityId $section): ?array
    {
        $rows = $this->sql->rows('sis_waitlist_state', ['section_id' => $section->value], 1);
        return $this->decodeState($rows[0] ?? null);
    }

    private function decodeState(?array $row): ?array
    {
        if ($row === null) {
            return null;
        }
        try {
            $version = filter_var($row["version"], FILTER_VALIDATE_INT);
            if (
                $version === false ||
                $version < 1 ||
                $version > 2000 ||
                !is_string($row["encrypted_state"]) ||
                strlen($row["encrypted_state"]) > 100000
            ) {
                throw new CorruptHistoryException();
            }
            return [
                "version" => $version,
                "projection" => json_decode(
                    $this->cipher->open($row["encrypted_state"]),
                    true,
                    12,
                    JSON_THROW_ON_ERROR,
                ),
            ];
        } catch (\Throwable) {
            throw new CorruptHistoryException();
        }
    }
    public function active(EntityId $section): array
    {
        $q = $this->sql->quote(...);
        return array_map(
            $this->row(...),
            $this->sql->fetch(
                "SELECT * FROM " .
                    $q("sis_waitlist_entries") .
                    " WHERE " .
                    $q("section_id") .
                    " = ? AND " .
                    $q("status") .
                    " = ? ORDER BY " .
                    $q("position"),
                [$section->value, "active"],
                101,
            ),
        );
    }
    public function save(EntityId $section, int $expected, array $projection, ?array $entry, array $schedule): void
    {
        $data = [
            "version" => $expected + 1,
            "encrypted_state" => $this->cipher->seal(json_encode($projection, JSON_THROW_ON_ERROR)),
        ] + self::schedule($schedule);
        if ($expected === 0) {
            $this->sql->insert("sis_waitlist_state", ["section_id" => $section->value] + $data);
        } elseif (
            $this->sql->update("sis_waitlist_state", $data, [
                "section_id" => $section->value,
                "version" => $expected,
            ]) !== 1
        ) {
            throw new ConcurrentModificationException("The waitlist changed. Refresh it.");
        }
        if ($entry === null) {
            return;
        }
        unset($entry["changed_at"]);
        $choice = $entry['student_credit_choice'] ?? null;
        unset($entry['student_credit_choice']);
        $data = ["section_id" => $section->value] + $entry + [
            'encrypted_credit_choice' => $choice === null ? null : $this->cipher->seal(
                json_encode($choice, JSON_THROW_ON_ERROR)
            ),
        ];
        if ($entry["status"] === "active") {
            $this->sql->insert("sis_waitlist_entries", $data);
        } elseif (
            $this->sql->update(
                "sis_waitlist_entries",
                ["status" => $entry["status"], "enrollment_id" => $entry["enrollment_id"]],
                ["id" => $entry["id"], "section_id" => $section->value, "status" => "active"],
            ) !== 1
        ) {
            throw new ConcurrentModificationException("The waitlist request changed.");
        }
    }
    public function rememberSchedule(EntityId $section, int $version, array $schedule): void
    {
        $schedule = self::schedule($schedule);
        $q = $this->sql->quote(...);
        $differs = [];
        foreach (array_keys($schedule) as $column) {
            $differs[] = $q($column) . " IS NULL OR " . $q($column) . " <> ?";
        }
        $this->sql->execute(
            "UPDATE " . $q("sis_waitlist_state") . " SET " . $q("next_due_at") . " = ?, " . $q("timed_offers")
                . " = ?, " . $q("held_offers") . " = ? WHERE " . $q("section_id") . " = ? AND " . $q("version")
                . " = ? AND (" . implode(" OR ", $differs) . ")",
            [...array_values($schedule), $section->value, $version, ...array_values($schedule)],
        );
    }

    /**
     * @param array{next_due_at:string,timed_offers:int,held_offers:int} $schedule
     * @return array{next_due_at:string,timed_offers:int,held_offers:int}
     */
    private static function schedule(array $schedule): array
    {
        $due = $schedule["next_due_at"] ?? null;
        $timed = $schedule["timed_offers"] ?? null;
        $held = $schedule["held_offers"] ?? null;
        if (
            !is_string($due) || preg_match('/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}Z$/D', $due) !== 1
            || !in_array($timed, [0, 1], true) || !is_int($held) || $held < 0 || $held > WaitlistPolicy::MAXIMUM_ACTIVE
        ) {
            throw new CorruptHistoryException();
        }
        return ["next_due_at" => $due, "timed_offers" => $timed, "held_offers" => $held];
    }

    public function sectionsDue(int $limit, string $now, ?string $after = null): array
    {
        $q = $this->sql->quote(...);
        $params = ["active"];
        $where = "e." . $q("status") . " = ?";
        if ($after !== null) {
            $where .= " AND e." . $q("section_id") . " > ?";
            $params[] = (new EntityId($after))->value;
        }
        array_push($params, $now, "A", "N");
        $state = static fn(string $column): string => "w." . $q($column);
        // Unknown facts, a missing state or section, an arrived deadline, or a seat that no enrollment counted
        // against capacity (active and pending, as the registration seat count) and no recorded offer holds.
        return array_map(
            static fn(array $row): string => (new EntityId((string) $row["section_id"]))->value,
            $this->sql->fetch(
                "SELECT DISTINCT e." . $q("section_id") . " FROM " . $q("sis_waitlist_entries") . " e LEFT JOIN "
                    . $q("sis_waitlist_state") . " w ON " . $state("section_id") . " = e." . $q("section_id")
                    . " LEFT JOIN " . $q("sis_sections") . " s ON s." . $q("id") . " = e." . $q("section_id")
                    . " WHERE " . $where . " AND (" . $state("section_id") . " IS NULL OR " . $state("next_due_at")
                    . " IS NULL OR " . $state("timed_offers") . " IS NULL OR " . $state("held_offers") . " IS NULL OR "
                    . $state("next_due_at") . " <= ? OR s." . $q("id") . " IS NULL OR (" . $state("timed_offers")
                    . " = 1 AND s." . $q("capacity") . " > " . $state("held_offers") . " + (SELECT COUNT(*) FROM "
                    . $q("sis_enrollments") . " n WHERE n." . $q("section_id") . " = s." . $q("id") . " AND n."
                    . $q("status") . " IN (?, ?)))) ORDER BY e." . $q("section_id"),
                $params,
                max(1, min(501, $limit)),
            ),
        );
    }

    public function sectionsWithActiveRequests(int $limit, ?string $after = null): array
    {
        $q = $this->sql->quote(...);
        $params = ["active"];
        $where = $q("status") . " = ?";
        if ($after !== null) {
            $where .= " AND " . $q("section_id") . " > ?";
            $params[] = (new EntityId($after))->value;
        }
        return array_map(
            static fn(array $row): string => (new EntityId((string) $row["section_id"]))->value,
            $this->sql->fetch(
                "SELECT DISTINCT " . $q("section_id") . " FROM " . $q("sis_waitlist_entries") .
                    " WHERE " . $where . " ORDER BY " . $q("section_id"),
                $params,
                max(1, min(501, $limit)),
            ),
        );
    }
    public function mine(EntityId $student, ?EntityId $after = null): array
    {
        $q = $this->sql->quote(...);
        return array_map(
            $this->row(...),
            $this->sql->fetch(
                "SELECT * FROM " .
                    $q("sis_waitlist_entries") .
                    " WHERE " .
                    $q("student_id") .
                    " = ?" .
                    ($after === null ? "" : " AND " . $q("id") . " < ?") .
                    " ORDER BY " .
                    $q("id") .
                    " DESC",
                $after === null ? [$student->value] : [$student->value, $after->value],
                11,
            ),
        );
    }
    private function row(array $row): array
    {
        try {
            foreach (["id", "section_id", "student_id", "person_id"] as $key) {
                new EntityId($row[$key]);
            }
            foreach (["position", "policy_position"] as $key) {
                $number = filter_var($row[$key], FILTER_VALIDATE_INT);
                if ($number === false || $number < 1 || $number > 2000) {
                    throw new CorruptHistoryException();
                }
                $row[$key] = $number;
            }
            if (
                !in_array($row["status"], ["active", "cancelled", "removed", "registered", "expired"], true) ||
                ($row["enrollment_id"] !== null) !== ($row["status"] === "registered")
            ) {
                throw new CorruptHistoryException();
            }
            if ($row["enrollment_id"] !== null) {
                new EntityId($row["enrollment_id"]);
            }
            $encrypted = $row['encrypted_credit_choice'];
            unset($row['encrypted_credit_choice']);
            if ($encrypted !== null) {
                if (!is_string($encrypted) || strlen($encrypted) > 4096) {
                    throw new CorruptHistoryException();
                }
                $choice = json_decode($this->cipher->open($encrypted), true, 8, JSON_THROW_ON_ERROR);
                $row['student_credit_choice'] = \Domain\Registration\ValueObject\SelectedRegistrationCredits::from(
                    $choice
                )->values();
            }
            return $row;
        } catch (\Throwable) {
            throw new CorruptHistoryException();
        }
    }
}
