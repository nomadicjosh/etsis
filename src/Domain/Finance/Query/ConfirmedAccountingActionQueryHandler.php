<?php

declare(strict_types=1);

namespace Domain\Finance\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Finance\Service\StudentLedgerService;

final readonly class ConfirmedAccountingActionQueryHandler implements QueryHandler
{
    public function __construct(
        private StudentLedgerService $ledger,
    ) {
    }

    /** @return array<string,mixed> */
    public function handle(ConfirmedAccountingActionQuery|Query $query): array
    {
        /** @var ConfirmedAccountingActionQuery $query */
        return $this->ledger->confirmed($query->token);
    }
}
