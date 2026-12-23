<?php

declare(strict_types=1);

namespace Domain\Aid\Command;

use Codefy\CommandBus\Command;
use Domain\Shared\ValueObject\EntityId;

/** Confirms a reviewed Pell cash payment outcome. */
final readonly class ConfirmPellCashOutcomeCommand implements Command
{
    public function __construct(
        public EntityId $student,
        public int $year,
        public EntityId $id,
        public int $version,
        #[\SensitiveParameter] public array $action,
        #[\SensitiveParameter] public string $reason,
        public EntityId $operation,
        #[\SensitiveParameter] public string $token,
    ) {
    }

    public function __debugInfo(): array
    {
        return array_merge(get_object_vars($this), array_fill_keys(['action', 'reason', 'token'], '[redacted]'));
    }
}
