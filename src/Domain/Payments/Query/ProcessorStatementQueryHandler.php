<?php

declare(strict_types=1);

namespace Domain\Payments\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Payments\Service\ProcessorStatementService;

final readonly class ProcessorStatementQueryHandler implements QueryHandler
{
    public function __construct(
        private ProcessorStatementService $statements,
    ) {
    }

    /** @return array<string,mixed> */
    public function handle(ProcessorStatementQuery|Query $query): array
    {
        /** @var ProcessorStatementQuery $query */
        return $this->statements->show($query->id, $query->offset);
    }
}
