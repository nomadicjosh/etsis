<?php

declare(strict_types=1);

namespace Domain\Aid\Command;

use Codefy\CommandBus\Command;
use Domain\Shared\ValueObject\EntityId;

/** Confirms a reviewed Pell bank return. */
final readonly class ConfirmPellReturnBankCommand implements Command
{
    public function __construct(
        public EntityId $student,
        public int $year,
        public EntityId $payment,
        public int $version,
        public ?int $accountVersion,
        public ?int $awardVersion,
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
