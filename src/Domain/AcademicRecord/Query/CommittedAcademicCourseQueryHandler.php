<?php

declare(strict_types=1);

namespace Domain\AcademicRecord\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\AcademicRecord\Service\AcademicCourseService;

final readonly class CommittedAcademicCourseQueryHandler implements QueryHandler
{
    public function __construct(private AcademicCourseService $courses)
    {
    }

    /** @return array<string, mixed> */
    public function handle(CommittedAcademicCourseQuery|Query $query): array
    {
        /** @var CommittedAcademicCourseQuery $query */
        $q = $query;
        return $this->courses->committed($q->student, $q->section, $q->token);
    }
}
