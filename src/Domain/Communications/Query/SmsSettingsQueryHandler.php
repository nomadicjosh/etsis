<?php

declare(strict_types=1);

namespace Domain\Communications\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Communications\Service\SmsSettingsService;

final readonly class SmsSettingsQueryHandler implements QueryHandler
{
    public function __construct(
        private SmsSettingsService $service,
    ) {
    }

    public function handle(SmsSettingsQuery|Query $query): array
    {
        /** @var SmsSettingsQuery $query */
        return $this->service->view();
    }
}
