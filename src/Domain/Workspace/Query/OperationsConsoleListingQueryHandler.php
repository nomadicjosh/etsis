<?php

declare(strict_types=1);

namespace Domain\Workspace\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Shared\Operations\ConsoleOperationService;

final readonly class OperationsConsoleListingQueryHandler implements QueryHandler
{
    public function __construct(
        private ConsoleOperationService $console,
    ) {
    }

    public function handle(OperationsConsoleListingQuery|Query $query): array
    {
        /** @var OperationsConsoleListingQuery $query */
        return $this->console->listing($query->after);
    }
}
