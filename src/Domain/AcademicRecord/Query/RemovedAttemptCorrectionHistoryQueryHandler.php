<?php

declare(strict_types=1);

namespace Domain\AcademicRecord\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\AcademicRecord\Service\RemovedAttemptCorrectionService;

final readonly class RemovedAttemptCorrectionHistoryQueryHandler implements QueryHandler
{
    public function __construct(private RemovedAttemptCorrectionService $corrections)
    {
    }

    /** @return array<string, mixed> */
    public function handle(RemovedAttemptCorrectionHistoryQuery|Query $query): array
    {
        /** @var RemovedAttemptCorrectionHistoryQuery $m */
        $m = $query;
        return $this->corrections->history($m->student, $m->section, $m->enrollment, $m->cursor);
    }
}
