<?php

declare(strict_types=1);

namespace Domain\Aid\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Aid\Service\AttendanceBudgetService;

final readonly class AttendanceBudgetNeedChoicesQueryHandler implements QueryHandler
{
    public function __construct(private AttendanceBudgetService $service)
    {
    }

    public function handle(AttendanceBudgetNeedChoicesQuery|Query $query): array
    {
        /** @var AttendanceBudgetNeedChoicesQuery $q */
        $q = $query;
        return $this->service->needChoices($q->account, $q->kind, $q->year, $q->after);
    }
}
