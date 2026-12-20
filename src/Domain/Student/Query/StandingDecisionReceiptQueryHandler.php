<?php

declare(strict_types=1);

namespace Domain\Student\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Student\Service\StudentStandingService;

final readonly class StandingDecisionReceiptQueryHandler implements QueryHandler
{
    public function __construct(private StudentStandingService $service)
    {
    }

    /** @return array<string,mixed> */
    public function handle(StandingDecisionReceiptQuery|Query $query): array
    {
        /** @var StandingDecisionReceiptQuery $m */
        $m = $query;
        return $this->service->decisionReceipt($m->student, $m->pursuit, $m->reference);
    }
}
