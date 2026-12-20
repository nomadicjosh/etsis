<?php

declare(strict_types=1);

namespace Domain\Tuition\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** Seal a review of a tuition repricing; nothing is recorded. */
final readonly class TuitionRepriceReviewQuery implements Query
{
    public function __construct(
        public EntityId $bill,
        public int $version,
        #[\SensitiveParameter] public string $reason,
    ) {
    }
}
