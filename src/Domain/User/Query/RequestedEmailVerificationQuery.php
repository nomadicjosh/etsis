<?php

declare(strict_types=1);

namespace Domain\User\Query;

use Codefy\QueryBus\Query;

/** The state an accepted verification request for this version answered with; records nothing. */
final readonly class RequestedEmailVerificationQuery implements Query
{
    public function __construct(
        public int $version,
    ) {
    }
}
