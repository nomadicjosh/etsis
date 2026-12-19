<?php

declare(strict_types=1);

namespace Domain\Registration\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Registration\Service\CourseDropService;

final readonly class CourseDropPlanReceiptQueryHandler implements QueryHandler
{
    public function __construct(private CourseDropService $service)
    {
    }

    /** @return array<string,mixed> */
    public function handle(CourseDropPlanReceiptQuery|Query $query): array
    {
        /** @var CourseDropPlanReceiptQuery $q */
        $q = $query;
        return $this->service->planReceipt($q->operation, $q->byStaff, $q->student);
    }
}
