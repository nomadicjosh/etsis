<?php

declare(strict_types=1);

namespace Domain\Communications\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Communications\Service\CampaignService;

final readonly class SmsComposerPolicyQueryHandler implements QueryHandler
{
    public function __construct(
        private CampaignService $service,
    ) {
    }

    public function handle(SmsComposerPolicyQuery|Query $query): array
    {
        /** @var SmsComposerPolicyQuery $query */
        return $this->service->smsPolicy();
    }
}
