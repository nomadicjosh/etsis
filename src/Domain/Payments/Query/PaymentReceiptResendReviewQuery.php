<?php

declare(strict_types=1);

namespace Domain\Payments\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** Seals a reviewed receipt resend; nothing is recorded. */
final readonly class PaymentReceiptResendReviewQuery implements Query
{
    public function __construct(
        public EntityId $receipt,
        public int $version,
        #[\SensitiveParameter] public string $reason,
    ) {
    }
}
