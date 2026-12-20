<?php

declare(strict_types=1);

namespace Domain\Tuition\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Tuition\Service\TuitionService;

final readonly class TuitionAssignmentQueryHandler implements QueryHandler
{
    public function __construct(
        private TuitionService $service,
    ) {
    }

    public function handle(TuitionAssignmentQuery|Query $query): array
    {
        /** @var TuitionAssignmentQuery $query */
        return $this->service->assignment($query->scope, $query->scopeId);
    }
}
