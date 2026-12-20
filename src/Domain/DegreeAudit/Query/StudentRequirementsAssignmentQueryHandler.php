<?php

declare(strict_types=1);

namespace Domain\DegreeAudit\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\DegreeAudit\Service\StudentRequirementsService;

final readonly class StudentRequirementsAssignmentQueryHandler implements QueryHandler
{
    public function __construct(private StudentRequirementsService $service)
    {
    }

    public function handle(StudentRequirementsAssignmentQuery|Query $query): array
    {
        /** @var StudentRequirementsAssignmentQuery $query */
        return $this->service->assigned($query->student, $query->assignment, $query->token);
    }
}
