<?php

declare(strict_types=1);

namespace Domain\Advising\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Advising\Service\AdvisorService;

final readonly class AdvisorDecisionReceiptQueryHandler implements QueryHandler
{
    public function __construct(private AdvisorService $service)
    {
    }

    /** @return array<string, mixed> */
    public function handle(AdvisorDecisionReceiptQuery|Query $query): array
    {
        /** @var AdvisorDecisionReceiptQuery $query */
        $q = $query;
        return $this->service->decisionReceipt($q->student, $q->pursuit, $q->reference);
    }
}
