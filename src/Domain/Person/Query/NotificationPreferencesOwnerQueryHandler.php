<?php

declare(strict_types=1);

namespace Domain\Person\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Shared\ValueObject\EntityId;
use Domain\Person\Service\NotificationPreferencesService;

final readonly class NotificationPreferencesOwnerQueryHandler implements QueryHandler
{
    public function __construct(
        private NotificationPreferencesService $service,
    ) {
    }

    public function handle(NotificationPreferencesOwnerQuery|Query $query): EntityId
    {
        /** @var NotificationPreferencesOwnerQuery $query */
        return $this->service->currentPerson();
    }
}
