<?php

declare(strict_types=1);

namespace Domain\Student\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Student\Service\StudentSpecializationService;

final readonly class StudentSpecializationRequirementsQueryHandler implements QueryHandler
{
    public function __construct(private StudentSpecializationService $service)
    {
    }

    public function handle(StudentSpecializationRequirementsQuery|Query $query): array
    {
        /** @var StudentSpecializationRequirementsQuery $query */
        return $this->service->assignedRequirements($query->student, $query->assignment, $query->specialization);
    }
}
