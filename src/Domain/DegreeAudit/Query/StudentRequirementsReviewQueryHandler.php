<?php

declare(strict_types=1);

namespace Domain\DegreeAudit\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\DegreeAudit\Service\StudentRequirementsService;

final readonly class StudentRequirementsReviewQueryHandler implements QueryHandler
{
    public function __construct(private StudentRequirementsService $service)
    {
    }

    public function handle(StudentRequirementsReviewQuery|Query $query): array
    {
        /** @var StudentRequirementsReviewQuery $query */
        return $this->service->review(
            $query->student,
            $query->assignment,
            $query->template,
            $query->requirementsVersion,
            $query->pursuitStart,
            $query->reason,
        );
    }
}
