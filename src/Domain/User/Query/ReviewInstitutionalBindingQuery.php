<?php

declare(strict_types=1);

namespace Domain\User\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** Seals a review proof for a binding change without recording it. */
final readonly class ReviewInstitutionalBindingQuery implements Query
{
    public function __construct(
        public EntityId $person,
        public int $version,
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
