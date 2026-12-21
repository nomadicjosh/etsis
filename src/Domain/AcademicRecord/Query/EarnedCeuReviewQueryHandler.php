<?php

declare(strict_types=1);

namespace Domain\AcademicRecord\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\AcademicRecord\Service\EarnedCeuService;

final readonly class EarnedCeuReviewQueryHandler implements QueryHandler
{
    public function __construct(private EarnedCeuService $service)
    {
    }

    /** @return array<string,mixed> */
    public function handle(EarnedCeuReviewQuery|Query $query): array
    {
        /** @var EarnedCeuReviewQuery $query */
        $m = $query;
        return $this->service->review(
            $m->student,
            $m->section,
            $m->enrollment,
            $m->expectedVersion,
            $m->expectedPosition,
            $m->earnedMilli,
            $m->effectiveOn,
            $m->reason,
            $m->acknowledged,
            $m->completedOn,
        );
    }
}
