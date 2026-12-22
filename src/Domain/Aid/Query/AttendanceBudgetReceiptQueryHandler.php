<?php

declare(strict_types=1);

namespace Domain\Aid\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Aid\Service\AttendanceBudgetService;

final readonly class AttendanceBudgetReceiptQueryHandler implements QueryHandler
{
    public function __construct(private AttendanceBudgetService $service)
    {
    }

    public function handle(AttendanceBudgetReceiptQuery|Query $query): ?array
    {
        /** @var AttendanceBudgetReceiptQuery $q */
        $q = $query;
        return $this->service->receipt($q->id, $q->account, $q->operation);
    }
}
