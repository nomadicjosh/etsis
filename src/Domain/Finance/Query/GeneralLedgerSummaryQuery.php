<?php

declare(strict_types=1);

namespace Domain\Finance\Query;

use Codefy\QueryBus\Query;

/** The general ledger summary for a period (an audited read). */
final readonly class GeneralLedgerSummaryQuery implements Query
{
    public function __construct(
        public string $currency,
        public string $startsOn,
        public string $endsOn,
        #[\SensitiveParameter] public ?string $token,
        public int $offset = 0,
    ) {
    }
}
