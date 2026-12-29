<?php

declare(strict_types=1);

namespace Domain\Student\Repository;

use Domain\Shared\ValueObject\EntityId;

/** Support records for standing reviews after academic corrections; callers authorize and own transactions. */
interface StandingCorrectionReviewRepository
{
    /** @return list<string> Students with queued rechecks, oldest first. */
    public function dueStudents(int $limit): array;

    /** @return list<string> Queued recheck identities for one student, at most $limit. */
    public function marks(EntityId $student, int $limit): array;

    /** @param list<string> $ids */
    public function clearMarks(array $ids): void;

    /** @return list<string> Pursuits with recorded standing periods for the student. */
    public function standingPursuits(EntityId $student): array;

    /** @return list<array<string,mixed>> Every review of one period, newest first. */
    public function forPeriod(EntityId $pursuit, string $period): array;

    /** @return list<array<string,mixed>> Open reviews of one pursuit. */
    public function openForPursuit(EntityId $pursuit): array;

    public function find(EntityId $id): ?array;

    public function insert(array $row): void;

    /** Update one review that still has the expected version; false when it changed. */
    public function update(EntityId $id, int $expectedVersion, array $changes): bool;

    /** @return list<array<string,mixed>> Reviews with student names for staff, newest first within status. */
    public function page(string $status, int $offset, int $limit): array;
}
