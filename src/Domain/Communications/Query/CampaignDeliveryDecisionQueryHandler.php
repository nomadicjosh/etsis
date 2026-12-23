<?php

declare(strict_types=1);

namespace Domain\Communications\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Communications\Service\CampaignBackgroundService;

final readonly class CampaignDeliveryDecisionQueryHandler implements QueryHandler
{
    public function __construct(
        private CampaignBackgroundService $service,
    ) {
    }

    public function handle(CampaignDeliveryDecisionQuery|Query $query): array
    {
        /** @var CampaignDeliveryDecisionQuery $query */
        return $this->service->deliveryReviewState($query->id, $query->delivery);
    }
}
