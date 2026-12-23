<?php

declare(strict_types=1);

namespace Domain\Communications\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** The deliveries a queue request created; records nothing. */
final readonly class QueuedCampaignQuery implements Query
{
    public function __construct(
        public EntityId $id,
        public array $recipients,
        public int $version,
    ) {
    }
}
