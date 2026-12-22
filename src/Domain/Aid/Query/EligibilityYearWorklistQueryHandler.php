<?php

declare(strict_types=1);

namespace Domain\Aid\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Aid\Service\EligibilityService;

final readonly class EligibilityYearWorklistQueryHandler implements QueryHandler
{
    public function __construct(private EligibilityService $service)
    {
    }

    public function handle(EligibilityYearWorklistQuery|Query $query): array
    {
        /** @var EligibilityYearWorklistQuery $q */
        $q = $query;
        return $this->service->yearWorklist($q->student, $q->year);
    }
}
