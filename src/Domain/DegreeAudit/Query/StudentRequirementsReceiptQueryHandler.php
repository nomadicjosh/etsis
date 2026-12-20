<?php

declare(strict_types=1);

namespace Domain\DegreeAudit\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\DegreeAudit\Service\StudentRequirementsService;

final readonly class StudentRequirementsReceiptQueryHandler implements QueryHandler
{
    public function __construct(private StudentRequirementsService $service)
    {
    }

    public function handle(StudentRequirementsReceiptQuery|Query $query): ?array
    {
        /** @var StudentRequirementsReceiptQuery $query */
        return $this->service->receipt($query->student, $query->assignment, $query->operation);
    }
}
