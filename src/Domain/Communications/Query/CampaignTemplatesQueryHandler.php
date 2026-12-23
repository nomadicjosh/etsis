<?php

declare(strict_types=1);

namespace Domain\Communications\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Communications\Service\CampaignService;

final readonly class CampaignTemplatesQueryHandler implements QueryHandler
{
    public function __construct(
        private CampaignService $service,
    ) {
    }

    public function handle(CampaignTemplatesQuery|Query $query): array
    {
        /** @var CampaignTemplatesQuery $query */
        return $this->service->templates($query->scope, $query->after);
    }
}
