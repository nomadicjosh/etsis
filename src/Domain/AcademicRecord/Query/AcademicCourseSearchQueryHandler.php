<?php

declare(strict_types=1);

namespace Domain\AcademicRecord\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\AcademicRecord\Service\AcademicCourseService;

final readonly class AcademicCourseSearchQueryHandler implements QueryHandler
{
    public function __construct(private AcademicCourseService $courses)
    {
    }

    /** @return array<string, mixed> */
    public function handle(AcademicCourseSearchQuery|Query $query): array
    {
        /** @var AcademicCourseSearchQuery $query */
        $q = $query;
        return $this->courses->search($q->student, $q->section, $q->enrollment, $q->search, $q->after);
    }
}
