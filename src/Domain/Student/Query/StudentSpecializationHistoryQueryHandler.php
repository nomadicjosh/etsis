<?php

declare(strict_types=1);

namespace Domain\Student\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Student\Service\StudentSpecializationService;

final readonly class StudentSpecializationHistoryQueryHandler implements QueryHandler
{
    public function __construct(private StudentSpecializationService $service)
    {
    }

    public function handle(StudentSpecializationHistoryQuery|Query $query): array
    {
        /** @var StudentSpecializationHistoryQuery $query */
        return $this->service->history($query->student, $query->assignment, $query->cursor);
    }
}
