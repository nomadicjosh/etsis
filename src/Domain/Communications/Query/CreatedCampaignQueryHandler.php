<?php

declare(strict_types=1);

namespace Domain\Communications\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Communications\Service\CampaignService;

final readonly class CreatedCampaignQueryHandler implements QueryHandler
{
    public function __construct(
        private CampaignService $service,
    ) {
    }

    public function handle(CreatedCampaignQuery|Query $query): array
    {
        /** @var CreatedCampaignQuery $query */
        return $this->service->created($query->id, $query->status);
    }
}
