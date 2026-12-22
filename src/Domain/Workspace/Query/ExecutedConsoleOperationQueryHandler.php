<?php

declare(strict_types=1);

namespace Domain\Workspace\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Shared\Operations\ConsoleOperationService;

final readonly class ExecutedConsoleOperationQueryHandler implements QueryHandler
{
    public function __construct(
        private ConsoleOperationService $console,
    ) {
    }

    public function handle(ExecutedConsoleOperationQuery|Query $query): array
    {
        /** @var ExecutedConsoleOperationQuery $query */
        return $this->console->executed($query->token);
    }
}
