<?php

declare(strict_types=1);

namespace Domain\Person\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Person\Service\NotificationPreferencesService;

final readonly class NotificationPreferencesQueryHandler implements QueryHandler
{
    public function __construct(
        private NotificationPreferencesService $service,
    ) {
    }

    public function handle(NotificationPreferencesQuery|Query $query): array
    {
        /** @var NotificationPreferencesQuery $query */
        return $this->service->view($query->person, $query->ownerOnly);
    }
}
