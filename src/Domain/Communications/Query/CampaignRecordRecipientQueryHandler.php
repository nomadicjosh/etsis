<?php

declare(strict_types=1);

namespace Domain\Communications\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Communications\Service\CampaignService;

final readonly class CampaignRecordRecipientQueryHandler implements QueryHandler
{
    public function __construct(
        private CampaignService $service,
    ) {
    }

    public function handle(CampaignRecordRecipientQuery|Query $query): array
    {
        /** @var CampaignRecordRecipientQuery $query */
        return $this->service->recordRecipient($query->source, $query->record);
    }
}
