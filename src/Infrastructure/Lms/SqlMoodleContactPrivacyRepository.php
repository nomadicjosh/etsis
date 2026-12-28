<?php

declare(strict_types=1);

namespace Infrastructure\Lms;

use Domain\Lms\Repository\MoodleContactPrivacyRepository;
use Domain\Shared\ValueObject\EntityId;
use Infrastructure\Persistence\SqlRecords;

final readonly class SqlMoodleContactPrivacyRepository implements MoodleContactPrivacyRepository
{
    private const string TABLE = "sis_moodle_contact_privacy";

    public function __construct(private SqlRecords $sql)
    {
    }

    public function due(EntityId $binding, int $before, int $limit): array
    {
        $q = $this->sql->quote(...);
        $rows = $this->sql->fetch(
            "SELECT l." . $q("person_id") . ", l." . $q("moodle_user_id") . ", p." . $q("checked_at") .
                " FROM " . $q("sis_moodle_person_links") . " l LEFT JOIN " . $q(self::TABLE) . " p ON p." .
                $q("binding_id") . " = l." . $q("binding_id") . " AND p." . $q("person_id") . " = l." .
                $q("person_id") . " WHERE l." . $q("binding_id") . " = ? AND (p." . $q("id") . " IS NULL OR p." .
                $q("checked_at") . " < ?) ORDER BY CASE WHEN p." . $q("id") . " IS NULL THEN 0 ELSE 1 END, p." .
                $q("checked_at") . ", l." . $q("person_id"),
            [$binding->value, $before],
            $limit,
        );
        return array_map(
            static fn(array $row): array => [
                "person_id" => (string) $row["person_id"],
                "moodle_user_id" => (string) $row["moodle_user_id"],
            ],
            $rows,
        );
    }

    public function observe(EntityId $binding, EntityId $person, string $moodleUser, bool $hidden, int $now): void
    {
        $row = $this->sql->rows(self::TABLE, ["binding_id" => $binding->value, "person_id" => $person->value], 1)[0]
        ?? null;
        if ($row === null) {
            // A first check that shows nothing to hide needs no Moodle call.
            $this->sql->insert(self::TABLE, [
                "id" => EntityId::generate()->value,
                "binding_id" => $binding->value,
                "person_id" => $person->value,
                "moodle_user_id" => $moodleUser,
                "hidden" => $hidden ? 1 : 0,
                "version" => 1,
                "applied_version" => $hidden ? 0 : 1,
                "checked_at" => $now,
                "lease_until" => 0,
                "attempts" => 0,
                "issue" => null,
            ]);
            return;
        }
        $changed = ((int) $row["hidden"] !== 0) !== $hidden || (string) $row["moodle_user_id"] !== $moodleUser;
        $version = (int) $row["version"];
        if ($version >= 2147483646) {
            throw new \RuntimeException("The contact privacy version needs operator review.");
        }
        $this->sql->update(
            self::TABLE,
            $changed
                ? [
                    "moodle_user_id" => $moodleUser,
                    "hidden" => $hidden ? 1 : 0,
                    "version" => $version + 1,
                    "checked_at" => $now,
                    "lease_until" => 0,
                    "attempts" => 0,
                    "issue" => null,
                ]
                : ["checked_at" => $now],
            ["id" => $row["id"], "version" => $version],
        );
    }

    public function claim(EntityId $binding, int $now, int $leaseSeconds): ?array
    {
        $q = $this->sql->quote(...);
        $row = $this->sql->fetch(
            "SELECT * FROM " . $q(self::TABLE) . " WHERE " . $q("binding_id") . " = ? AND " .
                $q("applied_version") . " < " . $q("version") . " AND " . $q("lease_until") . " <= ? ORDER BY " .
                $q("lease_until") . ", " . $q("id"),
            [$binding->value, $now],
            1,
        )[0] ?? null;
        if ($row === null) {
            return null;
        }
        $claimed = $this->sql->update(
            self::TABLE,
            ["lease_until" => $now + $leaseSeconds],
            ["id" => $row["id"], "version" => $row["version"], "lease_until" => $row["lease_until"]],
        );
        if ($claimed !== 1) {
            return null;
        }
        return [
            "id" => (string) $row["id"],
            "person_id" => (string) $row["person_id"],
            "moodle_user_id" => (string) $row["moodle_user_id"],
            "hidden" => (int) $row["hidden"] !== 0,
            "version" => (int) $row["version"],
            "attempts" => (int) $row["attempts"],
        ];
    }

    public function applied(EntityId $id, int $version): void
    {
        $this->sql->update(
            self::TABLE,
            ["applied_version" => $version, "lease_until" => 0, "attempts" => 0, "issue" => null],
            ["id" => $id->value, "version" => $version],
        );
    }

    public function retry(EntityId $id, int $version, int $retryAt, string $issue): void
    {
        $q = $this->sql->quote(...);
        $this->sql->execute(
            "UPDATE " . $q(self::TABLE) . " SET " . $q("lease_until") . " = ?, " . $q("attempts") . " = " .
                $q("attempts") . " + 1, " . $q("issue") . " = ? WHERE " . $q("id") . " = ? AND " . $q("version") .
                " = ?",
            [$retryAt, $issue, $id->value, $version],
        );
    }
}
