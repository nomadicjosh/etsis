<?php

declare(strict_types=1);

namespace Domain\Aid\Query;

use Codefy\QueryBus\Query;

/** Reads back a confirmed aid review; records nothing. */
final readonly class ConfirmedAidReviewQuery implements Query
{
    public function __construct(
        #[\SensitiveParameter] public string $token,
        public string $mode,
    ) {
    }

    public function __debugInfo(): array
    {
        return array_merge(get_object_vars($this), array_fill_keys(['token'], '[redacted]'));
    }
}
