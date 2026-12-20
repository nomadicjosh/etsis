<?php

declare(strict_types=1);

namespace Domain\Payments\Query;

use Codefy\QueryBus\Query;

/** Exchanges a payer link secret for a sealed browser session; the session is never stored. */
final readonly class PayerSessionGrantQuery implements Query
{
    public function __construct(
        #[\SensitiveParameter] public string $token,
    ) {
    }
}
