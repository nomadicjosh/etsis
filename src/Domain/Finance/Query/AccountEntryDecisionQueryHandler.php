<?php

declare(strict_types=1);

namespace Domain\Finance\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Finance\Service\AccountEntryReviewService;

final readonly class AccountEntryDecisionQueryHandler implements QueryHandler
{
    public function __construct(
        private AccountEntryReviewService $reviews,
    ) {
    }

    public function handle(AccountEntryDecisionQuery|Query $query): array
    {
        /** @var AccountEntryDecisionQuery $query */
        return $this->reviews->decided($query->action, $query->account, $query->source, $query->token);
    }
}
