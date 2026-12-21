<?php

declare(strict_types=1);

namespace Domain\AcademicRecord\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\AcademicRecord\Service\AcademicCourseService;

final readonly class AcademicCourseChoicesQueryHandler implements QueryHandler
{
    public function __construct(private AcademicCourseService $courses)
    {
    }

    /** @return array<string, mixed> */
    public function handle(AcademicCourseChoicesQuery|Query $query): array
    {
        /** @var AcademicCourseChoicesQuery $query */
        $q = $query;
        return $this->courses->choices($q->student, $q->section, $q->enrollment, $q->cursor, $q->course);
    }
}
