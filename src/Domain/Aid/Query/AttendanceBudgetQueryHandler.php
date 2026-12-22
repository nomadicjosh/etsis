<?php

declare(strict_types=1);

namespace Domain\Aid\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Aid\Service\AttendanceBudgetService;

final readonly class AttendanceBudgetQueryHandler implements QueryHandler
{
    public function __construct(private AttendanceBudgetService $service)
    {
    }

    public function handle(AttendanceBudgetQuery|Query $query): array
    {
        /** @var AttendanceBudgetQuery $q */
        $q = $query;
        return $this->service->show($q->id, $q->mode);
    }
}
