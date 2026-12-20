<?php

declare(strict_types=1);

namespace Domain\Finance\Query;

use Codefy\QueryBus\Query;

/** The result a confirmed billing batch recorded, for the staff member who confirmed it; it records nothing. */
final readonly class BillingBatchConfirmationQuery implements Query
{
    public function __construct(
        #[\SensitiveParameter] public string $token,
    ) {
    }
}
