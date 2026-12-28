<?php

declare(strict_types=1);

namespace Domain\Advising\Repository;

use Domain\Shared\ValueObject\EntityId;

/** Storage for advising record retention: policy, review queue, legal holds, decisions and the records themselves. */
interface AdvisingRetentionRepository
{
    /** @return array{years:int,version:int,updated_at:int,scan_after:?string} */
    public function policy(bool $lock = false): array;

    public function savePolicy(int $years, int $version, EntityId $actor, int $now): bool;

    public function saveScanCursor(?string $after): void;

    /** Students with any advising working record after the cursor, ordered. @return list<string> */
    public function studentsWithRecords(?string $after, int $limit): array;

    /**
     * What retention is measured from, for one student.
     *
     * @return array{last_enrolled_on:?string,enrolled_now:bool,latest_record_on:?string,earliest_on:?string,
     *     checkins:int,appointments:int,updates:int}
     */
    public function basis(EntityId $student, string $today): array;

    /** @return array<string,mixed>|null */
    public function queued(EntityId $id, bool $lock = false): ?array;

    /** @return array<string,mixed>|null */
    public function queuedFor(EntityId $student): ?array;

    /** @param array<string,mixed> $row */
    public function saveQueued(array $row): void;

    public function updateQueued(EntityId $id, int $version, array $changes): bool;

    public function removePending(EntityId $student): int;

    /** @return list<array<string,mixed>> */
    public function pending(?array $after, int $limit): array;

    /** @param list<string> $students @return array<string,array{name:string,institutional_id:?string}> */
    public function students(array $students): array;

    public function studentByInstitutionalId(string $institutionalId): ?string;

    public function studentExists(EntityId $student): bool;

    public function lockStudent(EntityId $student): void;

    /** @return array<string,mixed>|null */
    public function activeHold(EntityId $student): ?array;

    /** @return array<string,mixed>|null */
    public function latestReleasedHold(EntityId $student): ?array;

    /** @return array<string,mixed>|null */
    public function hold(EntityId $id, bool $lock = false): ?array;

    /** @return list<array<string,mixed>> */
    public function activeHolds(int $limit): array;

    /** @param array<string,mixed> $row */
    public function placeHold(array $row): void;

    /** @param array<string,mixed> $changes */
    public function releaseHold(EntityId $id, int $version, array $changes): bool;

    /** @return array<string,mixed>|null */
    public function decision(EntityId $operation): ?array;

    /** @param array<string,mixed> $row */
    public function recordDecision(array $row): void;

    public function disposed(EntityId $student): bool;

    /**
     * Remove the student's advising working records, their encrypted recovery copies and the personal notices that
     * point at them. Returns how many of each were removed.
     *
     * @return array{checkins:int,appointments:int,updates:int}
     */
    public function dispose(EntityId $student): array;
}
