<?php

declare(strict_types=1);

namespace Domain\AcademicRecord\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\AcademicRecord\Service\RemovedAttemptCorrectionService;

final readonly class RemovedAttemptCorrectionReceiptQueryHandler implements QueryHandler
{
    public function __construct(private RemovedAttemptCorrectionService $corrections)
    {
    }

    /** @return array<string, mixed> */
    public function handle(RemovedAttemptCorrectionReceiptQuery|Query $query): array
    {
        /** @var RemovedAttemptCorrectionReceiptQuery $m */
        $m = $query;
        return $this->corrections->receipt($m->student, $m->section, $m->enrollment, $m->operation);
    }
}
