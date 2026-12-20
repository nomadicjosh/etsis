<?php

declare(strict_types=1);

namespace Domain\Finance\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Finance\Service\AccountEntryReviewService;

final readonly class AccountDecisionReceiptQueryHandler implements QueryHandler
{
    public function __construct(
        private AccountEntryReviewService $reviews,
    ) {
    }

    public function handle(AccountDecisionReceiptQuery|Query $query): array
    {
        /** @var AccountDecisionReceiptQuery $query */
        return $this->reviews->decisionReceipt($query->action, $query->account, $query->source, $query->token);
    }
}
