<?php

declare(strict_types=1);

namespace Domain\Aid\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Aid\Service\AttendanceBudgetService;

final readonly class AttendanceBudgetTermsQueryHandler implements QueryHandler
{
    public function __construct(private AttendanceBudgetService $service)
    {
    }

    public function handle(AttendanceBudgetTermsQuery|Query $query): array
    {
        /** @var AttendanceBudgetTermsQuery $q */
        $q = $query;
        return $this->service->terms($q->after);
    }
}
