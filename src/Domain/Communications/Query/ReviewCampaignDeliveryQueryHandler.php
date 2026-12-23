<?php

declare(strict_types=1);

namespace Domain\Communications\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Communications\Service\CampaignBackgroundService;

final readonly class ReviewCampaignDeliveryQueryHandler implements QueryHandler
{
    public function __construct(
        private CampaignBackgroundService $service,
    ) {
    }

    public function handle(ReviewCampaignDeliveryQuery|Query $query): array
    {
        /** @var ReviewCampaignDeliveryQuery $query */
        return $this->service->review($query->id, $query->sendAt, $query->timezone);
    }
}
