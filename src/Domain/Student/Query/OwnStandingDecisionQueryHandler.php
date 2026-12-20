<?php

declare(strict_types=1);

namespace Domain\Student\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Student\Service\StudentStandingService;

final readonly class OwnStandingDecisionQueryHandler implements QueryHandler
{
    public function __construct(private StudentStandingService $service)
    {
    }

    /** @return array<string,mixed> */
    public function handle(OwnStandingDecisionQuery|Query $query): array
    {
        /** @var OwnStandingDecisionQuery $m */
        $m = $query;
        return $this->service->ownerDecision($m->student, $m->pursuit, $m->reference);
    }
}
