<?php

declare(strict_types=1);

namespace Domain\Communications\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Shared\ValueObject\EntityId;
use Domain\Communications\Service\SmsPreferencesService;

final readonly class SmsOwnerQueryHandler implements QueryHandler
{
    public function __construct(
        private SmsPreferencesService $service,
    ) {
    }

    public function handle(SmsOwnerQuery|Query $query): EntityId
    {
        /** @var SmsOwnerQuery $query */
        return $this->service->currentPerson();
    }
}
