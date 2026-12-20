<?php

declare(strict_types=1);

namespace Domain\Student\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Student\Service\StudentSpecializationService;

final readonly class StudentSpecializationRequirementReviewQueryHandler implements QueryHandler
{
    public function __construct(private StudentSpecializationService $service)
    {
    }

    public function handle(StudentSpecializationRequirementReviewQuery|Query $query): array
    {
        /** @var StudentSpecializationRequirementReviewQuery $query */
        return $this->service->reviewRequirements(
            $query->student,
            $query->assignment,
            $query->specialization,
            $query->revision,
            $query->template,
            $query->requirementsVersion,
            $query->reason,
        );
    }
}
