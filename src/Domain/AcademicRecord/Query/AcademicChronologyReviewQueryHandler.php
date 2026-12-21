<?php

declare(strict_types=1);

namespace Domain\AcademicRecord\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\AcademicRecord\Service\AcademicDetailsService;

final readonly class AcademicChronologyReviewQueryHandler implements QueryHandler
{
    public function __construct(private AcademicDetailsService $dates)
    {
    }

    /** @return array<string, mixed> */
    public function handle(AcademicChronologyReviewQuery|Query $query): array
    {
        /** @var AcademicChronologyReviewQuery $query */
        $q = $query;
        return $this->dates->reviewChronology(
            $q->student,
            $q->section,
            $q->enrollment,
            $q->academicOn,
            $q->completedOn,
            $q->version,
            $q->reason,
        );
    }
}
