<?php

declare(strict_types=1);

namespace Domain\Aid\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Aid\Service\EligibilityService;

final readonly class ConfirmedEligibilityQueryHandler implements QueryHandler
{
    public function __construct(private EligibilityService $service)
    {
    }

    public function handle(ConfirmedEligibilityQuery|Query $query): array
    {
        /** @var ConfirmedEligibilityQuery $q */
        $q = $query;
        return $this->service->confirmed(
            $q->id,
            $q->version,
            $q->student,
            $q->input,
            $q->reason,
            $q->operation,
            $q->token,
        );
    }
}
