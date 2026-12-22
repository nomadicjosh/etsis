<?php

declare(strict_types=1);

namespace Domain\Aid\Command;

use Codefy\CommandBus\Command;
use Domain\Shared\ValueObject\EntityId;

/** Confirms a reviewed federal file preparation. */
final readonly class PrepareFederalFileCommand implements Command
{
    public function __construct(
        public EntityId $student,
        public int $year,
        public int $awardVersion,
        #[\SensitiveParameter] public array $facts,
        #[\SensitiveParameter] public string $reason,
        public EntityId $file,
        public string $document,
        public EntityId $operation,
        #[\SensitiveParameter] public string $token,
    ) {
    }

    public function __debugInfo(): array
    {
        return array_merge(get_object_vars($this), array_fill_keys(['facts', 'reason', 'token'], '[redacted]'));
    }
}
