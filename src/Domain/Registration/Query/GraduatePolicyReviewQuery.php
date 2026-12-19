<?php

declare(strict_types=1);

namespace Domain\Registration\Query;

use Codefy\QueryBus\Query;

/** Issues a publication proof for the proposed rules; it records nothing. */
final readonly class GraduatePolicyReviewQuery implements Query
{
    public function __construct(
        public array $rules,
        public int $version,
        #[\SensitiveParameter] public string $reason,
    ) {
    }
}
