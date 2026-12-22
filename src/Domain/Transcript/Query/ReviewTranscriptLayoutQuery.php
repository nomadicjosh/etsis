<?php

declare(strict_types=1);

namespace Domain\Transcript\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** Reviews a layout publication and seals its proof; records only the review audit entry. */
final readonly class ReviewTranscriptLayoutQuery implements Query
{
    public function __construct(
        public ?EntityId $id,
        public int $version,
        #[\SensitiveParameter] /** @var array<mixed> */ public array $definition,
        #[\SensitiveParameter] public string $reason,
    ) {
    }

    public function __debugInfo(): array
    {
        return [
            'id' => $this->id,
            'version' => $this->version,
            'definition' => '[redacted]',
            'reason' => '[redacted]',
        ];
    }
}
