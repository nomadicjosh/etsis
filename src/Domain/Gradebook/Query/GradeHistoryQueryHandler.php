<?php

declare(strict_types=1);

namespace Domain\Gradebook\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Gradebook\Service\GradebookService;

final readonly class GradeHistoryQueryHandler implements QueryHandler
{
    public function __construct(private GradebookService $gradebook)
    {
    }

    /** @return array<string, mixed> */
    public function handle(GradeHistoryQuery|Query $query): array
    {
        /** @var GradeHistoryQuery $query */
        $q = $query;
        return $this->gradebook->gradeHistory($q->student, $q->section, $q->enrollment, $q->cursor);
    }
}
