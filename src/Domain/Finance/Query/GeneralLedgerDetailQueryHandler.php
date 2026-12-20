<?php

declare(strict_types=1);

namespace Domain\Finance\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Finance\Service\GeneralLedgerReportService;

final readonly class GeneralLedgerDetailQueryHandler implements QueryHandler
{
    public function __construct(
        private GeneralLedgerReportService $reports,
    ) {
    }

    /** @return array<string,mixed> */
    public function handle(GeneralLedgerDetailQuery|Query $query): array
    {
        /** @var GeneralLedgerDetailQuery $query */
        return $this->reports->detail($query->token, $query->account, $query->offset);
    }
}
