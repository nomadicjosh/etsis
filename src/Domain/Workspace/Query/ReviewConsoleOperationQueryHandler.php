<?php

declare(strict_types=1);

namespace Domain\Workspace\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Shared\Operations\ConsoleOperationService;

final readonly class ReviewConsoleOperationQueryHandler implements QueryHandler
{
    public function __construct(
        private ConsoleOperationService $console,
    ) {
    }

    public function handle(ReviewConsoleOperationQuery|Query $query): array
    {
        /** @var ReviewConsoleOperationQuery $query */
        return $this->console->review($query->action, $query->reason, $query->retryAfter, $query->previous);
    }
}
