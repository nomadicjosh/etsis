<?php

declare(strict_types=1);

namespace Domain\Aid\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Aid\Service\AttendanceBudgetService;

final readonly class ConfirmedAttendanceBudgetQueryHandler implements QueryHandler
{
    public function __construct(private AttendanceBudgetService $service)
    {
    }

    public function handle(ConfirmedAttendanceBudgetQuery|Query $query): array
    {
        /** @var ConfirmedAttendanceBudgetQuery $q */
        $q = $query;
        return $this->service->confirmed(
            $q->id,
            $q->version,
            $q->account,
            $q->input,
            $q->reason,
            $q->operation,
            $q->token,
        );
    }
}
