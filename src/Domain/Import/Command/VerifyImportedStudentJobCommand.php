<?php

declare(strict_types=1);

namespace Domain\Import\Command;

use Codefy\CommandBus\Command;
use Domain\Shared\ValueObject\EntityId;

/** Verifies the unverified records of one import job that the reviewer counted, up to 100 at a time. */
final readonly class VerifyImportedStudentJobCommand implements Command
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
