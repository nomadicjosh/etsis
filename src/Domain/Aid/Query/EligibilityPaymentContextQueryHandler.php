<?php

declare(strict_types=1);

namespace Domain\Aid\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Aid\Service\EligibilityService;

final readonly class EligibilityPaymentContextQueryHandler implements QueryHandler
{
    public function __construct(private EligibilityService $service)
    {
    }

    public function handle(EligibilityPaymentContextQuery|Query $query): array
    {
        /** @var EligibilityPaymentContextQuery $q */
        $q = $query;
        return $this->service->paymentContext($q->id);
    }
}
