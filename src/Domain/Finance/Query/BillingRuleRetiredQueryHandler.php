<?php

declare(strict_types=1);

namespace Domain\Finance\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Finance\Service\TermBillingService;

final readonly class BillingRuleRetiredQueryHandler implements QueryHandler
{
    public function __construct(
        private TermBillingService $billing,
    ) {
    }

    public function handle(BillingRuleRetiredQuery|Query $query): bool
    {
        /** @var BillingRuleRetiredQuery $query */
        return $this->billing->ruleRetired($query->rule);
    }
}
