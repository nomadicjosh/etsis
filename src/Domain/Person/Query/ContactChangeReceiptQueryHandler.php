<?php

declare(strict_types=1);

namespace Domain\Person\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Person\Service\ContactChangeReceipts;

final readonly class ContactChangeReceiptQueryHandler implements QueryHandler
{
    public function __construct(
        private ContactChangeReceipts $receipts,
    ) {
    }

    public function handle(ContactChangeReceiptQuery|Query $query): ?array
    {
        /** @var ContactChangeReceiptQuery $query */
        return $this->receipts->find(
            $query->person,
            $query->staff,
            $query->area,
            $query->version,
            $query->submission,
        );
    }
}
