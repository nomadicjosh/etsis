<?php

declare(strict_types=1);

namespace Domain\AcademicRecord\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** Seals a proof for an earned CEU decision; records nothing. */
final readonly class EarnedCeuReviewQuery implements Query
{
    public function __construct(
        public EntityId $student,
        public EntityId $section,
        public EntityId $enrollment,
        public int $expectedVersion,
        public int $expectedPosition,
        public ?int $earnedMilli,
        public string $effectiveOn,
        #[\SensitiveParameter] public string $reason,
        public bool $acknowledged,
        public ?string $completedOn = null,
    ) {
    }
}
