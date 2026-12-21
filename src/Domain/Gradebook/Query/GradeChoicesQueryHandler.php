<?php

declare(strict_types=1);

namespace Domain\Gradebook\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Gradebook\Service\GradebookService;

final readonly class GradeChoicesQueryHandler implements QueryHandler
{
    public function __construct(private GradebookService $gradebook)
    {
    }

    /** @return array<string, mixed> */
    public function handle(GradeChoicesQuery|Query $query): array
    {
        /** @var GradeChoicesQuery $query */
        $q = $query;
        return $this->gradebook->gradeChoices(
            $q->student,
            $q->section,
            assignment: $q->assignment,
            expectedEnrollment: $q->enrollment,
        );
    }
}
