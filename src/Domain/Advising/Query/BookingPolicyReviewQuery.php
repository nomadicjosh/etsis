<?php

declare(strict_types=1);

namespace Domain\Advising\Query;

use Codefy\QueryBus\Query;

/** Review a booking policy change and issue its proof. */
final readonly class BookingPolicyReviewQuery implements Query
{
    public function __construct(
        public array $rules,
        public int $version,
        #[\SensitiveParameter] public string $reason,
    ) {
    }
}
