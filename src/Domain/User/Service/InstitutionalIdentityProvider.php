<?php

declare(strict_types=1);

namespace Domain\User\Service;

use Domain\User\ValueObject\InstitutionalIdentity;
use Domain\User\ValueObject\InstitutionalLoginChallenge;
use Domain\User\ValueObject\InstitutionalSsoConnection;

interface InstitutionalIdentityProvider
{
    public function authorization(
        InstitutionalSsoConnection $connection,
        InstitutionalLoginChallenge $challenge,
    ): string;

    /** Caller also consumes a one-use, browser-bound attempt before calling the provider. */
    public function exchange(
        InstitutionalSsoConnection $connection,
        InstitutionalLoginChallenge $challenge,
        #[\SensitiveParameter] string $state,
        #[\SensitiveParameter] string $code,
    ): InstitutionalIdentity;
}
