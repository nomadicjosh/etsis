<?php

declare(strict_types=1);

namespace Domain\Communications\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** Background delivery progress for a message. */
final readonly class CampaignDeliveryProgressQuery implements Query
{
    public function __construct(
        public EntityId $id,
    ) {
    }
}
