<?php

declare(strict_types=1);

namespace Domain\Student\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Student\Service\StudentSpecializationService;

final readonly class StudentSpecializationRequirementAssignmentQueryHandler implements QueryHandler
{
    public function __construct(private StudentSpecializationService $service)
    {
    }

    public function handle(StudentSpecializationRequirementAssignmentQuery|Query $query): array
    {
        /** @var StudentSpecializationRequirementAssignmentQuery $query */
        return $this->service->requirementsAssigned(
            $query->student,
            $query->assignment,
            $query->specialization,
            $query->token,
        );
    }
}
