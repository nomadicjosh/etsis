<?php

declare(strict_types=1);

namespace Domain\Gradebook\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** Seals a reviewed grading-scale change; records nothing. */
final readonly class GradingScaleReviewQuery implements Query
{
    public function __construct(
        public ?EntityId $program,
        public ?\Domain\Gradebook\ValueObject\GradingScaleDefinition $definition,
        #[\SensitiveParameter] public string $reason,
        public string $revision,
    ) {
    }
}
