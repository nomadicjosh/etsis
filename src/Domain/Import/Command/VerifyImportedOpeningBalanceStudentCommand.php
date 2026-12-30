<?php

declare(strict_types=1);

namespace Domain\Import\Command;

use Codefy\CommandBus\Command;
use Domain\Shared\ValueObject\EntityId;

/** Verifies the unverified imported opening balances of one student that the reviewer counted. */
final readonly class VerifyImportedOpeningBalanceStudentCommand implements Command
{
    public function __construct(
        public EntityId $student,
        public ?EntityId $job,
        public int $expected,
        #[\SensitiveParameter] public string $reason,
    ) {
    }

    public function __debugInfo(): array
    {
        return ['student' => $this->student->value, 'job' => $this->job?->value, 'expected' => $this->expected,
            'reason' => '[redacted]'];
    }
}
