<?php

declare(strict_types=1);

namespace Domain\Finance\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Finance\Service\GeneralLedgerReportService;

final readonly class GeneralLedgerSummaryQueryHandler implements QueryHandler
{
    public function __construct(
        private GeneralLedgerReportService $reports,
    ) {
    }

    /** @return array<string,mixed> */
    public function handle(GeneralLedgerSummaryQuery|Query $query): array
    {
        /** @var GeneralLedgerSummaryQuery $query */
        return $this->reports->summary(
            $query->currency,
            $query->startsOn,
            $query->endsOn,
            $query->token,
            $query->offset,
        );
    }
}
