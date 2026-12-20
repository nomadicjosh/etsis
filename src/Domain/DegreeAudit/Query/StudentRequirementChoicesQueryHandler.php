<?php

declare(strict_types=1);

namespace Domain\DegreeAudit\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\DegreeAudit\Service\StudentRequirementsService;

final readonly class StudentRequirementChoicesQueryHandler implements QueryHandler
{
    public function __construct(private StudentRequirementsService $service)
    {
    }

    public function handle(StudentRequirementChoicesQuery|Query $query): array
    {
        /** @var StudentRequirementChoicesQuery $query */
        return $this->service->choices($query->student, $query->assignment, $query->cursor);
    }
}
