<?php

declare(strict_types=1);

namespace Domain\Gradebook\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Gradebook\Service\GradebookService;

final readonly class CommittedFinalGradeQueryHandler implements QueryHandler
{
    public function __construct(private GradebookService $gradebook)
    {
    }

    /** @return array<string, mixed> */
    public function handle(CommittedFinalGradeQuery|Query $query): array
    {
        /** @var CommittedFinalGradeQuery $query */
        $q = $query;
        return $this->gradebook->committedFinalGrade($q->student, $q->section, $q->token);
    }
}
