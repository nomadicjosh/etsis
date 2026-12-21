<?php

declare(strict_types=1);

namespace Domain\AcademicRecord\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\AcademicRecord\Service\RemovedAttemptCorrectionService;

final readonly class RemovedAttemptCorrectionLookupQueryHandler implements QueryHandler
{
    public function __construct(private RemovedAttemptCorrectionService $corrections)
    {
    }

    /** @return array<string, mixed> */
    public function handle(RemovedAttemptCorrectionLookupQuery|Query $query): array
    {
        /** @var RemovedAttemptCorrectionLookupQuery $m */
        $m = $query;
        return $this->corrections->findReceipt($m->student, $m->operation);
    }
}
