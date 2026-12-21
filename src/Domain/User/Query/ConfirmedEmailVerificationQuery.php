<?php

declare(strict_types=1);

namespace Domain\User\Query;

use Codefy\QueryBus\Query;

/** The state an accepted confirmation of this link answered with; records nothing and never returns the link. */
final readonly class ConfirmedEmailVerificationQuery implements Query
{
    public function __construct(
        #[\SensitiveParameter] public string $token,
    ) {
    }
}
