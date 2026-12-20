<?php

declare(strict_types=1);

namespace Domain\Tuition\Query;

use Codefy\QueryBus\Query;

/** The result of a confirmed refund review; reading it records nothing. */
final readonly class ConfirmedRefundReviewQuery implements Query
{
    public function __construct(
        #[\SensitiveParameter] public string $token,
    ) {
    }
}
