<?php

declare(strict_types=1);

namespace Domain\ServiceFee\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** Seal a review of a fee payment, waiver, refund or reassessment; nothing is recorded. */
final readonly class ServiceFeeReviewQuery implements Query
{
    public function __construct(
        public EntityId $fee,
        public string $action,
        public array $details,
        #[\SensitiveParameter] public string $reason,
    ) {
    }
}
