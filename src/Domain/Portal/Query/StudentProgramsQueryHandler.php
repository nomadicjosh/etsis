<?php

declare(strict_types=1);

namespace Domain\Portal\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Portal\Service\StudentProgressService;

/** The service limits the page to the signed-in owner; staff permissions cannot select another student. */
final readonly class StudentProgramsQueryHandler implements QueryHandler
{
    public function __construct(
        private StudentProgressService $progress,
    ) {
    }

    public function handle(StudentProgramsQuery|Query $query): array
    {
        /** @var StudentProgramsQuery $query */
        return $this->progress->programs($query->student, $query->after);
    }
}
