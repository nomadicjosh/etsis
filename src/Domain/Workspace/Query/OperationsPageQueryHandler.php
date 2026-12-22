<?php

declare(strict_types=1);

namespace Domain\Workspace\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Workspace\Service\OperationsService;

final readonly class OperationsPageQueryHandler implements QueryHandler
{
    public function __construct(
        private OperationsService $operations,
    ) {
    }

    public function handle(OperationsPageQuery|Query $query): array
    {
        /** @var OperationsPageQuery $query */
        return $this->operations->page($query->context, $query->id, $query->after, $query->search, $query->gradeStatus);
    }
}
