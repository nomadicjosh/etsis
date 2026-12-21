<?php

declare(strict_types=1);

namespace Domain\User\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** Reads back an accepted binding change; records nothing. */
final readonly class RecordedInstitutionalBindingQuery implements Query
{
    public function __construct(
        public EntityId $person,
        public int $version,
        #[\SensitiveParameter] public array $input,
        #[\SensitiveParameter] public string $reason,
        public EntityId $operation,
        #[\SensitiveParameter] public string $token,
    ) {
    }

    /** @return array<string, string> */
    public function __debugInfo(): array
    {
        return ['redacted' => 'institutional sign-in input'];
    }
}
