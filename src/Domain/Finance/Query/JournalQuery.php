<?php

declare(strict_types=1);

namespace Domain\Finance\Query;

use Codefy\QueryBus\Query;
use Domain\Finance\ValueObject\JournalId;

/** A journal with its lines and the accounting source it came from. */
final readonly class JournalQuery implements Query
{
    public function __construct(
        public JournalId $journal,
    ) {
    }
}
