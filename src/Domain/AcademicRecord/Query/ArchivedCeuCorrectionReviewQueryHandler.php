<?php

declare(strict_types=1);

namespace Domain\AcademicRecord\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\AcademicRecord\Service\ArchivedCeuCorrectionService;

final readonly class ArchivedCeuCorrectionReviewQueryHandler implements QueryHandler
{
    public function __construct(private ArchivedCeuCorrectionService $service)
    {
    }

    /** @return array<string,mixed> */
    public function handle(ArchivedCeuCorrectionReviewQuery|Query $query): array
    {
        /** @var ArchivedCeuCorrectionReviewQuery $query */
        $m = $query;
        return $this->service->review(
            $m->student,
            $m->section,
            $m->enrollment,
            $m->award,
            $m->version,
            $m->earnedMilli,
            $m->completedOn,
            $m->reason,
        );
    }
}
