<?php

declare(strict_types=1);

namespace Domain\Communications\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** One message for its owner or administrator. */
final readonly class CampaignQuery implements Query
{
    public function __construct(
        public EntityId $id,
    ) {
    }
}
