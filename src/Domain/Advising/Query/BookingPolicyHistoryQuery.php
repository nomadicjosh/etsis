<?php

declare(strict_types=1);

namespace Domain\Advising\Query;

use Codefy\QueryBus\Query;

/** Earlier appointment booking policies (an audited read). */
final readonly class BookingPolicyHistoryQuery implements Query
{
    public function __construct(
        public ?int $before,
    ) {
    }
}
