<?php

declare(strict_types=1);

namespace Domain\Import\Command;

use Codefy\CommandBus\Command;
use Domain\Shared\ValueObject\EntityId;

/** Rejects one unverified imported opening balance with a reason; the row and its history are kept. */
final readonly class RejectImportedOpeningBalanceCommand implements Command
{
    public function __construct(
        public EntityId $record,
        public int $version,
        #[\SensitiveParameter] public string $reason,
    ) {
    }

    public function __debugInfo(): array
    {
        return ['record' => $this->record->value, 'version' => $this->version, 'reason' => '[redacted]'];
    }
}
