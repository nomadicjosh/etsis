<?php

declare(strict_types=1);

namespace Domain\Communications\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** Review background delivery and seal a confirmation proof. */
final readonly class ReviewCampaignDeliveryQuery implements Query
{
    public function __construct(
        public EntityId $id,
        public ?string $sendAt = null,
        public ?string $timezone = null,
    ) {
    }
}
