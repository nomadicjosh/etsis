<?php

declare(strict_types=1);

namespace Domain\Admissions\Repository;

use Domain\Shared\ValueObject\EntityId;

/** Storage for uploaded document retention review: periods, review list, decisions and the facts they are measured from. */
interface DocumentRetentionReviewRepository
{
    /**
     * @return array{applicant_years:int,student_years:int,version:int,updated_at:int,scan_after:?string}
     */
    public function policy(bool $lock = false): array;

    public function savePolicy(int $applicantYears, int $studentYears, int $version, EntityId $actor, int $now): bool;

    public function saveScanCursor(?string $after): void;

    /** People with an uploaded document that has not been removed, after the cursor, ordered. @return list<string> */
    public function peopleWithDocuments(?string $after, int $limit): array;

    /** Retained (not removed or being removed) document rows of one person, oldest first. @return list<array<string,mixed>> */
    public function documents(EntityId $person): array;

    /** The person's applications. @return list<array{id:string,status:string}> */
    public function applications(EntityId $person): array;

    /**
     * Enrollment facts for the person's student record, if any.
     *
     * @return array{student:bool,last_enrolled_on:?string,enrolled_now:bool}
     */
    public function enrollment(EntityId $person, string $today): array;

    /** @return array<string,mixed>|null */
    public function queued(EntityId $id, bool $lock = false): ?array;

    /** @return array<string,mixed>|null */
    public function queuedFor(EntityId $person): ?array;

    /** @param array<string,mixed> $row */
    public function saveQueued(array $row): void;

    /** @param array<string,mixed> $changes */
    public function updateQueued(EntityId $id, int $version, array $changes): bool;

    public function removePending(EntityId $person): int;

    /** @param array{eligible_on:string,id:string}|null $after @return list<array<string,mixed>> */
    public function pending(?array $after, int $limit): array;

    /** @param list<string> $people @return array<string,array{name:string,institutional_id:?string}> */
    public function people(array $people): array;

    /** @return array<string,mixed>|null */
    public function decision(EntityId $operation): ?array;

    /** @param array<string,mixed> $row */
    public function recordDecision(array $row): void;
}
