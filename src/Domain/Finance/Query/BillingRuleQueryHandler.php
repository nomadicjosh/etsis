<?php

declare(strict_types=1);

namespace Domain\Finance\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Finance\Service\TermBillingService;

final readonly class BillingRuleQueryHandler implements QueryHandler
{
    public function __construct(
        private TermBillingService $billing,
    ) {
    }

    public function handle(BillingRuleQuery|Query $query): array
    {
        /** @var BillingRuleQuery $query */
        $rule = $this->billing->get($query->rule);

        return [
            "id" => (string) $rule->aggregateId(),
            "name" => $rule->name(),
            "kind" => $rule->kind(),
            "pricing_basis" => $rule->basis()->value,
            "term_id" => $rule->termId()->value,
            "program_id" => $rule->programId()?->value,
            "amount_minor" => $rule->amount()->minor,
            "currency" => $rule->amount()->currency,
            "amount_decimal" => $rule->amount()->decimal(),
            "retired" => $rule->isRetired(),
            "position" => $rule->playhead(),
        ];
    }
}
