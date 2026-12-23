<?php

declare(strict_types=1);

namespace Domain\Communications\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Communications\Service\CampaignService;

final readonly class QueuedCampaignQueryHandler implements QueryHandler
{
    public function __construct(
        private CampaignService $service,
    ) {
    }

    public function handle(QueuedCampaignQuery|Query $query): array
    {
        /** @var QueuedCampaignQuery $query */
        return $this->service->queued($query->id, $query->recipients, $query->version);
    }
}
