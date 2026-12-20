<?php

declare(strict_types=1);

namespace Domain\Payments\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Payments\Service\ProcessorStatementService;

final readonly class ProcessorStatementsQueryHandler implements QueryHandler
{
    public function __construct(
        private ProcessorStatementService $statements,
    ) {
    }

    /** @return array<string,mixed> */
    public function handle(ProcessorStatementsQuery|Query $query): array
    {
        /** @var ProcessorStatementsQuery $query */
        return $this->statements->directory($query->after);
    }
}
