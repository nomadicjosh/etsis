<?php

declare(strict_types=1);

namespace Domain\AcademicRecord\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\AcademicRecord\Service\AcademicDetailsService;

final readonly class AcademicDateReviewQueryHandler implements QueryHandler
{
    public function __construct(private AcademicDetailsService $dates)
    {
    }

    /** @return array<string, mixed> */
    public function handle(AcademicDateReviewQuery|Query $query): array
    {
        /** @var AcademicDateReviewQuery $query */
        $q = $query;
        return $this->dates->review(
            $q->student,
            $q->section,
            $q->enrollment,
            $q->date,
            $q->version,
            $q->reason,
            kind: $q->kind,
        );
    }
}
