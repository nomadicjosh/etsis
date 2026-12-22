<?php

declare(strict_types=1);

namespace Domain\Transcript\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** Reads back a layout publication with the publication's own checks; records nothing. */
final readonly class PublishedTranscriptLayoutQuery implements Query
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
