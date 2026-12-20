<?php

declare(strict_types=1);

namespace Domain\ServiceFee\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** A fee's decision and payment timeline for staff or the owner. */
final readonly class ServiceFeeTimelineQuery implements Query
{
    public function __construct(
        public EntityId $fee,
        public string $channel,
        public int $before = 201,
        public ?int $paymentVersion = null,
        public ?int $adjustmentVersion = null,
    ) {
    }
}
