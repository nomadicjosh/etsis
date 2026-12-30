<?php

declare(strict_types=1);

namespace Domain\Import\Command;

use Codefy\CommandBus\Command;
use Domain\Shared\ValueObject\EntityId;

/** Corrects a verified imported course grade or its credits; the original stays in the history. */
final readonly class CorrectImportedCourseworkCommand implements Command
{
    public function __construct(
        public EntityId $record,
        public int $version,
        public int $attemptedMilli,
        public string $gradeCode,
        #[\SensitiveParameter] public string $reason,
    ) {
    }

    public function __debugInfo(): array
    {
        return ['record' => $this->record->value, 'version' => $this->version, 'reason' => '[redacted]'];
    }
}
