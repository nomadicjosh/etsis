<?php

declare(strict_types=1);

namespace Domain\Communications\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Communications\Service\CampaignService;

final readonly class ReviewCampaignRecipientsQueryHandler implements QueryHandler
{
    public function __construct(
        private CampaignService $service,
    ) {
    }

    public function handle(ReviewCampaignRecipientsQuery|Query $query): array
    {
        /** @var ReviewCampaignRecipientsQuery $query */
        return $this->service->reviewRecipients($query->id, $query->recipients, $query->version);
    }
}
