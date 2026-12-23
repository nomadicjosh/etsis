<?php

declare(strict_types=1);

namespace Domain\Communications\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** The review state of one delivery. */
final readonly class CampaignDeliveryDecisionQuery implements Query
{
    public function __construct(
        public EntityId $id,
        public EntityId $delivery,
    ) {
    }
}
