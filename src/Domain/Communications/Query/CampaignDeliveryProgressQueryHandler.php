<?php

declare(strict_types=1);

namespace Domain\Communications\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Communications\Service\CampaignBackgroundService;

final readonly class CampaignDeliveryProgressQueryHandler implements QueryHandler
{
    public function __construct(
        private CampaignBackgroundService $service,
    ) {
    }

    public function handle(CampaignDeliveryProgressQuery|Query $query): array
    {
        /** @var CampaignDeliveryProgressQuery $query */
        return $this->service->status($query->id);
    }
}
