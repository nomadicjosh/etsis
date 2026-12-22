<?php

declare(strict_types=1);

namespace Domain\Communications\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Communications\Service\NotificationEmailService;

final readonly class NotificationEmailQueryHandler implements QueryHandler
{
    public function __construct(
        private NotificationEmailService $service,
    ) {
    }

    public function handle(NotificationEmailQuery|Query $query): array
    {
        /** @var NotificationEmailQuery $query */
        return $this->service->view($query->person, $query->after);
    }
}
