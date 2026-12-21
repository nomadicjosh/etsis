<?php

declare(strict_types=1);

namespace Domain\AcademicRecord\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\AcademicRecord\Service\RemovedAttemptCorrectionService;

final readonly class RemovedAttemptCorrectionQueryHandler implements QueryHandler
{
    public function __construct(private RemovedAttemptCorrectionService $corrections)
    {
    }

    /** @return array<string, mixed> */
    public function handle(RemovedAttemptCorrectionQuery|Query $query): array
    {
        /** @var RemovedAttemptCorrectionQuery $m */
        $m = $query;
        return $this->corrections->view($m->student, $m->section, $m->enrollment);
    }
}
