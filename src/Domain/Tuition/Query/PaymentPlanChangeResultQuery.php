<?php

declare(strict_types=1);

namespace Domain\Tuition\Query;

use Codefy\QueryBus\Query;

/** The result of an accepted payment plan review, read without recording anything. */
final readonly class PaymentPlanChangeResultQuery implements Query
{
    public function __construct(
        #[\SensitiveParameter] public string $token,
    ) {
    }
}
