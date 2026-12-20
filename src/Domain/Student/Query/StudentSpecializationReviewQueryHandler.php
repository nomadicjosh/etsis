<?php

declare(strict_types=1);

namespace Domain\Student\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Student\Service\StudentSpecializationService;

final readonly class StudentSpecializationReviewQueryHandler implements QueryHandler
{
    public function __construct(private StudentSpecializationService $service)
    {
    }

    public function handle(StudentSpecializationReviewQuery|Query $query): array
    {
        /** @var StudentSpecializationReviewQuery $query */
        return $this->service->review(
            $query->student,
            $query->assignment,
            $query->revision,
            $query->specializationIds,
            $query->reason,
        );
    }
}
