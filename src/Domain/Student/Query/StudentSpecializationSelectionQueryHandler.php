<?php

declare(strict_types=1);

namespace Domain\Student\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Student\Service\StudentSpecializationService;

final readonly class StudentSpecializationSelectionQueryHandler implements QueryHandler
{
    public function __construct(private StudentSpecializationService $service)
    {
    }

    public function handle(StudentSpecializationSelectionQuery|Query $query): array
    {
        /** @var StudentSpecializationSelectionQuery $query */
        return $this->service->committed($query->student, $query->assignment, $query->token);
    }
}
