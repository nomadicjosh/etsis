<?php

declare(strict_types=1);

namespace Domain\Transcript\Query;

use Codefy\QueryBus\Query;

/** Reviews a calculation publication and seals its proof; records only the review audit entry. */
final readonly class ReviewTranscriptCalculationPolicyQuery implements Query
{
    public function __construct(
        public int $version,
        #[\SensitiveParameter] /** @var array<mixed> */ public array $definition,
        #[\SensitiveParameter] public string $reason,
    ) {
    }

    public function __debugInfo(): array
    {
        return [
            'version' => $this->version,
            'definition' => '[redacted]',
            'reason' => '[redacted]',
        ];
    }
}
