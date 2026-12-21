<?php

declare(strict_types=1);

namespace Domain\AcademicRecord\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\AcademicRecord\Service\AcademicDetailsService;

final readonly class AcademicDetailsReviewQueryHandler implements QueryHandler
{
    public function __construct(private AcademicDetailsService $dates)
    {
    }

    /** @return array<string, mixed> */
    public function handle(AcademicDetailsReviewQuery|Query $query): array
    {
        /** @var AcademicDetailsReviewQuery $query */
        $q = $query;
        return $this->dates->reviewDetails(
            $q->student,
            $q->section,
            $q->enrollment,
            $q->academicOn,
            $q->completedOn,
            $q->postingTerm,
            $q->version,
            $q->reason,
            $q->effectiveOn,
        );
    }
}
