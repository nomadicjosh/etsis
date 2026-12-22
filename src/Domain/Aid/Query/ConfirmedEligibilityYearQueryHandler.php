<?php

declare(strict_types=1);

namespace Domain\Aid\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Aid\Service\EligibilityService;

final readonly class ConfirmedEligibilityYearQueryHandler implements QueryHandler
{
    public function __construct(private EligibilityService $service)
    {
    }

    public function handle(ConfirmedEligibilityYearQuery|Query $query): array
    {
        /** @var ConfirmedEligibilityYearQuery $q */
        $q = $query;
        return $this->service->confirmedYear($q->student, $q->input, $q->reason, $q->operation, $q->token);
    }
}
