<?php

declare(strict_types=1);

namespace Domain\Payments\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Payments\Service\ProcessorStatementService;

final readonly class StartedProcessorStatementQueryHandler implements QueryHandler
{
    public function __construct(
        private ProcessorStatementService $statements,
    ) {
    }

    /** @return array<string,mixed> */
    public function handle(StartedProcessorStatementQuery|Query $query): array
    {
        /** @var StartedProcessorStatementQuery $query */
        return $this->statements->started($query->connection, $query->payout);
    }
}
