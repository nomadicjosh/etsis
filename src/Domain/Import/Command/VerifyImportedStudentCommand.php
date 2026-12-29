<?php

declare(strict_types=1);

namespace Domain\Import\Command;

use Codefy\CommandBus\Command;
use Domain\Shared\ValueObject\EntityId;

/** Verifies one imported student record, creating the student. */
final readonly class VerifyImportedStudentCommand implements Command
{
    public function __construct(
        public EntityId $id,
        public int $version,
        #[\SensitiveParameter] public string $reason,
    ) {
    }

    public function __debugInfo(): array
    {
        return ['id' => $this->id->value, 'version' => $this->version, 'reason' => '[redacted]'];
    }
}
