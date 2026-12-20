<?php

declare(strict_types=1);

namespace Domain\Student\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Student\Service\StudentSpecializationService;

final readonly class StudentSpecializationRequirementChoicesQueryHandler implements QueryHandler
{
    public function __construct(private StudentSpecializationService $service)
    {
    }

    public function handle(StudentSpecializationRequirementChoicesQuery|Query $query): array
    {
        /** @var StudentSpecializationRequirementChoicesQuery $query */
        return $this->service->requirementChoices(
            $query->student,
            $query->assignment,
            $query->specialization,
            $query->cursor,
        );
    }
}
