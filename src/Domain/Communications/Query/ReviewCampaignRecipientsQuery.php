<?php

declare(strict_types=1);

namespace Domain\Communications\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** Review a message and its recipients before queuing. */
final readonly class ReviewCampaignRecipientsQuery implements Query
{
    public function __construct(
        public EntityId $id,
        public array $recipients,
        public int $version,
    ) {
    }
}
