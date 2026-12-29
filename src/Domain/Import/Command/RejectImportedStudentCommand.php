<?php

declare(strict_types=1);

namespace Domain\Import\Command;

use Codefy\CommandBus\Command;
use Domain\Shared\ValueObject\EntityId;

/** Rejects one imported student record; the record is kept, marked rejected. */
final readonly class RejectImportedStudentCommand implements Command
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
