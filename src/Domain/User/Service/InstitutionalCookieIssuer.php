<?php

declare(strict_types=1);

namespace Domain\User\Service;

use Domain\Shared\ValueObject\EntityId;
use Domain\User\ValueObject\{InstitutionalBoundAccount, InstitutionalLoginCookie};

/** Internal only, inside the verified current binding's atomic acceptance callback. */
interface InstitutionalCookieIssuer
{
    public function issue(InstitutionalBoundAccount $bound, EntityId $reference): InstitutionalLoginCookie;
}
