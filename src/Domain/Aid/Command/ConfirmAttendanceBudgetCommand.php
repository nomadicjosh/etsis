<?php

declare(strict_types=1);

namespace Domain\Aid\Command;

use Codefy\CommandBus\Command;
use Domain\Shared\ValueObject\EntityId;

/** Confirms a reviewed attendance budget. */
final readonly class ConfirmAttendanceBudgetCommand implements Command
{
    public function __construct(
        public EntityId $id,
        public int $version,
        public ?EntityId $account,
        #[\SensitiveParameter] public array $input,
        #[\SensitiveParameter] public string $reason,
        public EntityId $operation,
        #[\SensitiveParameter] public string $token,
    ) {
    }

    public function __debugInfo(): array
    {
        return array_merge(get_object_vars($this), array_fill_keys(['input', 'reason', 'token'], '[redacted]'));
    }
}
