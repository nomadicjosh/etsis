<?php

declare(strict_types=1);

namespace Domain\DegreeAudit\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\DegreeAudit\Service\StudentRequirementsService;

final readonly class StudentRequirementsHistoryQueryHandler implements QueryHandler
{
    public function __construct(private StudentRequirementsService $service)
    {
    }

    public function handle(StudentRequirementsHistoryQuery|Query $query): array
    {
        /** @var StudentRequirementsHistoryQuery $query */
        return $this->service->history($query->student, $query->assignment, $query->cursor);
    }
}
