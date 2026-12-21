<?php

declare(strict_types=1);

namespace Domain\User\Query;

use Codefy\QueryBus\Query;

/** Seals a review proof for a settings change without saving it. */
final readonly class ReviewInstitutionalSsoSettingsQuery implements Query
{
    public function __construct(
        public string $provider,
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
