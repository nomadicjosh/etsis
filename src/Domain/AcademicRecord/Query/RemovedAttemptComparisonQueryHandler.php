<?php

declare(strict_types=1);

namespace Domain\AcademicRecord\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\AcademicRecord\Service\RemovedAttemptCorrectionService;

final readonly class RemovedAttemptComparisonQueryHandler implements QueryHandler
{
    public function __construct(private RemovedAttemptCorrectionService $corrections)
    {
    }

    /** @return array<string, mixed> */
    public function handle(RemovedAttemptComparisonQuery|Query $query): array
    {
        /** @var RemovedAttemptComparisonQuery $m */
        $m = $query;
        return $this->corrections->compare($m->student, $m->section, $m->enrollment, $m->later, $m->laterRemoved);
    }
}
