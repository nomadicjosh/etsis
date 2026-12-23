<?php

declare(strict_types=1);

namespace Domain\Communications\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Communications\Service\CampaignService;

final readonly class CampaignQueryHandler implements QueryHandler
{
    public function __construct(
        private CampaignService $service,
    ) {
    }

    public function handle(CampaignQuery|Query $query): array
    {
        /** @var CampaignQuery $query */
        return $this->service->show($query->id);
    }
}
