<?php

declare(strict_types=1);

namespace Domain\Payments\Query;

use Codefy\QueryBus\Query;

/** The result of an accepted receipt resend, read without recording anything. */
final readonly class PaymentReceiptResendResultQuery implements Query
{
    public function __construct(
        #[\SensitiveParameter] public string $token,
    ) {
    }
}
