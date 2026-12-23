<?php

declare(strict_types=1);

namespace Domain\Communications\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** A newly created message or template; records nothing. */
final readonly class CreatedCampaignQuery implements Query
{
    public function __construct(
        public EntityId $id,
        public string $status,
    ) {
    }
}
