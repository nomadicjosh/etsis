<?php

declare(strict_types=1);

namespace Domain\Workspace\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Shared\Operations\ConsoleOperationService;

final readonly class OperationsConsoleAvailableQueryHandler implements QueryHandler
{
    public function __construct(
        private ConsoleOperationService $console,
    ) {
    }

    public function handle(OperationsConsoleAvailableQuery|Query $query): bool
    {
        /** @var OperationsConsoleAvailableQuery $query */
        return $this->console->available();
    }
}
