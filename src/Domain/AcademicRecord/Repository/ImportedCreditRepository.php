<?php

declare(strict_types=1);

namespace Domain\AcademicRecord\Repository;

use Domain\Shared\ValueObject\EntityId;

/** Current-state rows for imported academic credits: the shared credit row plus its import source row. */
interface ImportedCreditRepository
{
    /** The import source row naming this credit, or null when the credit was not imported. */
    public function source(EntityId $credit): ?array;

    /** Current credit facts in snapshot shape, or null. */
    public function credit(EntityId $credit): ?array;

    /** @param array<string,mixed> $source @param array<string,mixed> $credit */
    public function create(array $source, array $credit): void;

    /** @param array<string,mixed> $credit */
    public function project(array $credit, int $expectedVersion): void;

    /** Queue the GPA-based standing check in the same transaction as the academic change. */
    public function markStandingRecheck(EntityId $student): void;
}
