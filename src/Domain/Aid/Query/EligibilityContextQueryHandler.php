<?php

declare(strict_types=1);

namespace Domain\Aid\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Aid\Service\EligibilityService;

final readonly class EligibilityContextQueryHandler implements QueryHandler
{
    public function __construct(private EligibilityService $service)
    {
    }

    public function handle(EligibilityContextQuery|Query $query): array
    {
        /** @var EligibilityContextQuery $q */
        $q = $query;
        return $this->service->context($q->student, $q->year, $q->pursuit, $q->period, $q->source);
    }
}
