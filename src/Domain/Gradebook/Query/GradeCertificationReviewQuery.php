<?php

declare(strict_types=1);

namespace Domain\Gradebook\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** Seal a review proof for certifying a class's grades. */
final readonly class GradeCertificationReviewQuery implements Query
{
    public function __construct(
        public EntityId $section,
        #[\SensitiveParameter] public string $reason,
        public bool $acknowledged,
    ) {
    }
}
