<?php

declare(strict_types=1);

namespace Domain\Import\Query;

use Codefy\QueryBus\Query;

/** Reads back a queued import review for its owner; records nothing. */
final readonly class SubmittedImportReviewQuery implements Query
{
    public function __construct(
        #[\SensitiveParameter] public string $token,
    ) {
    }

    public function __debugInfo(): array
    {
        return array_merge(get_object_vars($this), ['token' => '[redacted]']);
    }
}
