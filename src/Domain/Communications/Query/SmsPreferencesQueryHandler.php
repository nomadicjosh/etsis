<?php

declare(strict_types=1);

namespace Domain\Communications\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Communications\Service\SmsPreferencesService;

final readonly class SmsPreferencesQueryHandler implements QueryHandler
{
    public function __construct(
        private SmsPreferencesService $service,
    ) {
    }

    public function handle(SmsPreferencesQuery|Query $query): array
    {
        /** @var SmsPreferencesQuery $query */
        return $this->service->view($query->person);
    }
}
