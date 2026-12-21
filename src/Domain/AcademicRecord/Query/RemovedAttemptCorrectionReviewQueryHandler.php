<?php

declare(strict_types=1);

namespace Domain\AcademicRecord\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\AcademicRecord\Service\RemovedAttemptCorrectionService;

final readonly class RemovedAttemptCorrectionReviewQueryHandler implements QueryHandler
{
    public function __construct(private RemovedAttemptCorrectionService $corrections)
    {
    }

    /** @return array<string, mixed> */
    public function handle(RemovedAttemptCorrectionReviewQuery|Query $query): array
    {
        /** @var RemovedAttemptCorrectionReviewQuery $m */
        $m = $query;
        return $this->corrections->review($m->student, $m->section, $m->enrollment, $m->version, $m->milli, $m->reason);
    }
}
