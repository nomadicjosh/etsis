<?php

declare(strict_types=1);

namespace Domain\Portal\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Portal\Service\StudentProgressService;

/** Uses the bounded canonical progress calculation; the pursuit must belong to the signed-in owner. */
final readonly class StudentDegreeProgressQueryHandler implements QueryHandler
{
    public function __construct(
        private StudentProgressService $progress,
    ) {
    }

    public function handle(StudentDegreeProgressQuery|Query $query): array
    {
        /** @var StudentDegreeProgressQuery $query */
        return $this->progress->review($query->student, $query->assignment);
    }
}
