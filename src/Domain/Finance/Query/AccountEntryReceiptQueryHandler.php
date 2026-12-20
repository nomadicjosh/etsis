<?php

declare(strict_types=1);

namespace Domain\Finance\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Finance\Service\AccountEntryReviewService;

final readonly class AccountEntryReceiptQueryHandler implements QueryHandler
{
    public function __construct(
        private AccountEntryReviewService $reviews,
    ) {
    }

    public function handle(AccountEntryReceiptQuery|Query $query): array
    {
        /** @var AccountEntryReceiptQuery $query */
        return $this->reviews->receipt($query->account, $query->operation);
    }
}
