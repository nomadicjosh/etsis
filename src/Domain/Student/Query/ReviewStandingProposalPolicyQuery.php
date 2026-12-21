<?php

declare(strict_types=1);

namespace Domain\Student\Query;

use Codefy\QueryBus\Query;

/** Reviews standing proposal rules and issues the review proof. */
final readonly class ReviewStandingProposalPolicyQuery implements Query
{
    public function __construct(
        public array $rules,
        public int $version,
        #[\SensitiveParameter] public string $reason,
    ) {
    }
}
