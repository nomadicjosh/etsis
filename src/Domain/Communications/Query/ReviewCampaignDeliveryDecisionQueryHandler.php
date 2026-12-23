<?php

declare(strict_types=1);

namespace Domain\Communications\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Communications\Service\CampaignBackgroundService;

final readonly class ReviewCampaignDeliveryDecisionQueryHandler implements QueryHandler
{
    public function __construct(
        private CampaignBackgroundService $service,
    ) {
    }

    public function handle(ReviewCampaignDeliveryDecisionQuery|Query $query): array
    {
        /** @var ReviewCampaignDeliveryDecisionQuery $query */
        return $this->service->reviewDeliveryDecision(
            $query->id,
            $query->delivery,
            $query->decision,
            $query->reason,
            $query->evidence,
        );
    }
}
