<?php

declare(strict_types=1);

namespace Domain\AcademicRecord\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\AcademicRecord\Service\RemovedAttemptCorrectionService;

final readonly class RemovedAttemptCorrectionConfirmationQueryHandler implements QueryHandler
{
    public function __construct(private RemovedAttemptCorrectionService $corrections)
    {
    }

    /** @return array<string, mixed> */
    public function handle(RemovedAttemptCorrectionConfirmationQuery|Query $query): array
    {
        /** @var RemovedAttemptCorrectionConfirmationQuery $m */
        $m = $query;
        return $this->corrections->confirmed(
            $m->student,
            $m->section,
            $m->enrollment,
            $m->operation,
            $m->version,
            $m->milli,
            $m->reason,
            $m->proof,
        );
    }
}
