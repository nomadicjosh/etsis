<?php

declare(strict_types=1);

namespace Domain\Communications\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Communications\Service\CampaignService;

final readonly class CampaignStudentRecipientsQueryHandler implements QueryHandler
{
    public function __construct(
        private CampaignService $service,
    ) {
    }

    public function handle(CampaignStudentRecipientsQuery|Query $query): array
    {
        /** @var CampaignStudentRecipientsQuery $query */
        return $this->service->studentRecipients($query->students);
    }
}
