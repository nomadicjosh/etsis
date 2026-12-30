<?php

declare(strict_types=1);

namespace Domain\Import\Command;

use Codefy\CommandBus\Command;
use Domain\Shared\ValueObject\EntityId;

/** Verifies the unverified imported opening balances of the students of one job that the reviewer counted, up to 100. */
final readonly class VerifyImportedOpeningBalanceJobCommand implements Command
{
    public function __construct(
        public EntityId $job,
        public int $expected,
        #[\SensitiveParameter] public string $reason,
    ) {
    }

    public function __debugInfo(): array
    {
        return ['job' => $this->job->value, 'expected' => $this->expected, 'reason' => '[redacted]'];
    }
}
