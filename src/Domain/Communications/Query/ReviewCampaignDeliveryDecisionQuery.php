<?php

declare(strict_types=1);

namespace Domain\Communications\Query;

use Codefy\QueryBus\Query;
use Domain\Communications\Enum\DeliveryReviewDecision;
use Domain\Shared\ValueObject\EntityId;

/** Review a delivery decision and seal a confirmation proof. */
final readonly class ReviewCampaignDeliveryDecisionQuery implements Query
{
    public function __construct(
        public EntityId $id,
        public EntityId $delivery,
        public DeliveryReviewDecision $decision,
        #[\SensitiveParameter] public string $reason,
        #[\SensitiveParameter] public ?string $evidence = null,
    ) {
    }
}
