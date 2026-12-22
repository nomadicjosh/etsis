<?php

declare(strict_types=1);

namespace Domain\Transcript\Command;

use Codefy\CommandBus\Command;
use Domain\Shared\ValueObject\EntityId;

/** Publishes a reviewed transcript layout revision. */
final readonly class PublishTranscriptLayoutCommand implements Command
{
    public function __construct(
        public EntityId $id,
        public int $version,
        #[\SensitiveParameter] /** @var array<mixed> */ public array $definition,
        #[\SensitiveParameter] public string $reason,
        public EntityId $operation,
        #[\SensitiveParameter] public string $token,
    ) {
    }

    public function __debugInfo(): array
    {
        return [
            'id' => $this->id,
            'version' => $this->version,
            'definition' => '[redacted]',
            'reason' => '[redacted]',
            'operation' => $this->operation,
            'token' => '[redacted]',
        ];
    }
}
