<?php

declare(strict_types=1);

namespace Domain\Finance\Query;

use Codefy\QueryBus\Query;

/** Review activating the opening ledger. */
final readonly class ReviewOpeningActivationQuery implements Query
{
    public function __construct(
        public string $currency,
        #[\SensitiveParameter] public string $reconciliation,
        #[\SensitiveParameter] public string $reason,
    ) {
    }
}
