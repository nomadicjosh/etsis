<?php

declare(strict_types=1);

namespace Domain\AcademicRecord\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\AcademicRecord\Service\AcademicCourseService;

final readonly class AcademicCourseReviewQueryHandler implements QueryHandler
{
    public function __construct(private AcademicCourseService $courses)
    {
    }

    /** @return array<string, mixed> */
    public function handle(AcademicCourseReviewQuery|Query $query): array
    {
        /** @var AcademicCourseReviewQuery $query */
        $q = $query;
        return $this->courses->review(
            $q->student,
            $q->section,
            $q->enrollment,
            $q->courseVersion,
            $q->version,
            $q->effectiveOn,
            $q->reason,
            $q->course,
        );
    }
}
