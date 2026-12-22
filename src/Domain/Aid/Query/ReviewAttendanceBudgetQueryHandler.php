<?php

declare(strict_types=1);

namespace Domain\Aid\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Aid\Service\AttendanceBudgetService;

final readonly class ReviewAttendanceBudgetQueryHandler implements QueryHandler
{
    public function __construct(private AttendanceBudgetService $service)
    {
    }

    public function handle(ReviewAttendanceBudgetQuery|Query $query): array
    {
        /** @var ReviewAttendanceBudgetQuery $q */
        $q = $query;
        return $this->service->review($q->id, $q->version, $q->account, $q->input, $q->reason);
    }
}
