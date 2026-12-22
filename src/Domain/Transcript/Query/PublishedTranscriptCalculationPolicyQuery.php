<?php

declare(strict_types=1);

namespace Domain\Transcript\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** Reads back a calculation publication with the publication's own checks; records nothing. */
final readonly class PublishedTranscriptCalculationPolicyQuery implements Query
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
