<?php

declare(strict_types=1);

namespace Domain\Payments\Query;

use Codefy\QueryBus\Query;

/** What the payer session may see and do now. */
final readonly class PayerSessionStateQuery implements Query
{
    public function __construct(
        #[\SensitiveParameter] public string $cookie,
    ) {
    }
}
