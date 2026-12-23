<?php

declare(strict_types=1);

namespace Domain\Aid\Query;

use Codefy\QueryBus\Query;

/** Reviews a Pell settings change and seals a proof. */
final readonly class ReviewPellSettingsQuery implements Query
{
    public function __construct(
        public int $year,
        public int $version,
        #[\SensitiveParameter] public array $input,
        #[\SensitiveParameter] public string $reason,
    ) {
    }

    public function __debugInfo(): array
    {
        return array_merge(get_object_vars($this), array_fill_keys(['input', 'reason'], '[redacted]'));
    }
}
