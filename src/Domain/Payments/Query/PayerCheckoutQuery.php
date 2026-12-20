<?php

declare(strict_types=1);

namespace Domain\Payments\Query;

use Codefy\QueryBus\Query;

/** The hosted page of the payer session's opened checkout; reading it starts no provider session. */
final readonly class PayerCheckoutQuery implements Query
{
    public function __construct(
        #[\SensitiveParameter] public string $cookie,
    ) {
    }
}
