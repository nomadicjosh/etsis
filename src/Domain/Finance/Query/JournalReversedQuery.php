<?php

declare(strict_types=1);

namespace Domain\Finance\Query;

use Codefy\QueryBus\Query;
use Domain\Finance\ValueObject\JournalId;

/** Whether a journal a reversal names is already reversed; it records nothing. */
final readonly class JournalReversedQuery implements Query
{
    public function __construct(
        public JournalId $journal,
    ) {
    }
}
