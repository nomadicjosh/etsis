<?php

declare(strict_types=1);

namespace Domain\Workspace\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Shared\Operations\ConsoleOperationService;

final readonly class ConsoleOperationQueryHandler implements QueryHandler
{
    public function __construct(
        private ConsoleOperationService $console,
    ) {
    }

    public function handle(ConsoleOperationQuery|Query $query): array
    {
        /** @var ConsoleOperationQuery $query */
        return $this->console->show($query->id);
    }
}
