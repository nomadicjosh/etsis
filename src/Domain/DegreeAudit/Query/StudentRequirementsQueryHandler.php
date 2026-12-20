<?php

declare(strict_types=1);

namespace Domain\DegreeAudit\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\DegreeAudit\Service\StudentRequirementsService;

final readonly class StudentRequirementsQueryHandler implements QueryHandler
{
    public function __construct(private StudentRequirementsService $service)
    {
    }

    public function handle(StudentRequirementsQuery|Query $query): array
    {
        /** @var StudentRequirementsQuery $query */
        return $this->service->view($query->student, $query->assignment);
    }
}
