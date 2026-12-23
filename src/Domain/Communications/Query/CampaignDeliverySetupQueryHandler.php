<?php

declare(strict_types=1);

namespace Domain\Communications\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Communications\Service\CampaignBackgroundService;

final readonly class CampaignDeliverySetupQueryHandler implements QueryHandler
{
    public function __construct(
        private CampaignBackgroundService $service,
    ) {
    }

    public function handle(CampaignDeliverySetupQuery|Query $query): array
    {
        /** @var CampaignDeliverySetupQuery $query */
        return $this->service->setup($query->id);
    }
}
