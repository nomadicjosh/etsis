<?php

declare(strict_types=1);

namespace Domain\Payments\Query;

use Codefy\QueryBus\Query;

/** The audited status of an accepted receipt resend. */
final readonly class PaymentReceiptResendStatusQuery implements Query
{
    public function __construct(
        #[\SensitiveParameter] public string $token,
    ) {
    }
}
