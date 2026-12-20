<?php

declare(strict_types=1);

namespace Domain\Finance\Command;

use Codefy\CommandBus\Command;
use Domain\Finance\ValueObject\JournalId;

/** Reverse a manual journal; a repeated reversal keeps the original. */
final readonly class ReverseJournalCommand implements Command
{
    public function __construct(
        public JournalId $journal,
        public int $position,
        #[\SensitiveParameter] public string $reason,
    ) {
    }
}
