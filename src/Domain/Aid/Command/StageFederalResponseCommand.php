<?php

declare(strict_types=1);

namespace Domain\Aid\Command;

use Codefy\CommandBus\Command;
use Domain\Shared\ValueObject\EntityId;

/** Retains an uploaded COD response under the caller's id. */
final readonly class StageFederalResponseCommand implements Command
{
    public function __construct(
        public EntityId $file,
        public int $version,
        #[\SensitiveParameter] public string $bytes,
        #[\SensitiveParameter] public array $facts,
        public bool $web,
        public EntityId $response,
    ) {
    }

    public function __debugInfo(): array
    {
        return array_merge(get_object_vars($this), array_fill_keys(['bytes', 'facts'], '[redacted]'));
    }
}
