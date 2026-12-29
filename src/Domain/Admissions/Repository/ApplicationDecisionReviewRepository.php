<?php

declare(strict_types=1);

namespace Domain\Admissions\Repository;

use Domain\Shared\ValueObject\EntityId;

/**
 * Sealed office review flags for answers corrected after a recorded admissions decision. Working casework only:
 * the decision and the corrected answers themselves stay in the protected admissions history.
 */
interface ApplicationDecisionReviewRepository
{
    /** @return array<string,mixed>|null The application's open flag. */
    public function open(EntityId $application): ?array;

    /** @return array<string,mixed>|null */
    public function find(EntityId $application, EntityId $id): ?array;

    /** @return list<array<string,mixed>> Every flag ever opened against this decision, oldest first. */
    public function forDecision(EntityId $application, string $decision): array;

    /** @param array<string,mixed> $review */
    public function save(array $review, ?int $expectedVersion): void;

    /** Closes the application's open flag because a later admissions decision was recorded. */
    public function supersede(EntityId $application, string $at): void;
}
