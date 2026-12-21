<?php

declare(strict_types=1);

namespace Domain\User\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** Seals a review proof for an ownership correction without recording it. */
final readonly class ReviewInstitutionalOwnershipCorrectionQuery implements Query
{
    public function __construct(
        public EntityId $source,
        #[\SensitiveParameter] public array $input,
        #[\SensitiveParameter] public string $reason,
    ) {
    }

    /** @return array<string, string> */
    public function __debugInfo(): array
    {
        return ['redacted' => 'institutional sign-in input'];
    }
}
