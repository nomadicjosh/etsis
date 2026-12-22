<?php

declare(strict_types=1);

namespace Domain\Aid\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Aid\Service\EligibilityService;

final readonly class EligibilityChoicesQueryHandler implements QueryHandler
{
    public function __construct(private EligibilityService $service)
    {
    }

    public function handle(EligibilityChoicesQuery|Query $query): array
    {
        /** @var EligibilityChoicesQuery $q */
        $q = $query;
        return $this->service->choices($q->student, $q->kind, $q->year, $q->after);
    }
}
