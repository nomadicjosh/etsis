<?php

declare(strict_types=1);

namespace Domain\Transcript\Command;

use Codefy\CommandBus\Command;
use Domain\Shared\ValueObject\EntityId;

/** Publishes reviewed transcript calculation profiles. */
final readonly class PublishTranscriptCalculationPolicyCommand implements Command
{
    public function __construct(
        public EntityId $operation,
        public int $version,
        #[\SensitiveParameter] /** @var array<mixed> */ public array $definition,
        #[\SensitiveParameter] public string $reason,
        public string $revision,
        #[\SensitiveParameter] public string $token,
    ) {
    }

    public function __debugInfo(): array
    {
        return [
            'operation' => $this->operation,
            'version' => $this->version,
            'definition' => '[redacted]',
            'reason' => '[redacted]',
            'revision' => $this->revision,
            'token' => '[redacted]',
        ];
    }
}
