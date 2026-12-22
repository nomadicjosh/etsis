<?php

declare(strict_types=1);

namespace Domain\Aid\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Aid\Service\AttendanceBudgetService;

final readonly class AttendanceBudgetsQueryHandler implements QueryHandler
{
    public function __construct(private AttendanceBudgetService $service)
    {
    }

    public function handle(AttendanceBudgetsQuery|Query $query): array
    {
        /** @var AttendanceBudgetsQuery $q */
        $q = $query;
        return $this->service->index($q->account, $q->after, $q->mode, choices: $q->choices);
    }
}
