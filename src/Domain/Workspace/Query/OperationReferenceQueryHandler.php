<?php

declare(strict_types=1);

namespace Domain\Workspace\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Shared\ValueObject\EntityId;
use Domain\Workspace\Service\OperationsService;

final readonly class OperationReferenceQueryHandler implements QueryHandler
{
    public function __construct(
        private OperationsService $operations,
    ) {
    }

    public function handle(OperationReferenceQuery|Query $query): EntityId
    {
        /** @var OperationReferenceQuery $query */
        return $this->operations->operationId();
    }
}
