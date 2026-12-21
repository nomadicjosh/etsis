<?php

declare(strict_types=1);

namespace Domain\User\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Shared\Operations\MaintenanceMode;

final readonly class MaintenancePausedQueryHandler implements QueryHandler
{
    public function __construct(
        private MaintenanceMode $maintenance,
    ) {
    }

    public function handle(MaintenancePausedQuery|Query $query): bool
    {
        /** @var MaintenancePausedQuery $query */
        return $this->maintenance->status()->paused();
    }
}
