<?php

declare(strict_types=1);

namespace Domain\Advising\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** Times a student may book with their advisors. */
final readonly class AdvisingBookingChoicesQuery implements Query
{
    public function __construct(
        public EntityId $student,
        public EntityId $pursuit,
        public ?EntityId $host,
        public ?string $date,
        public ?EntityId $window,
    ) {
    }
}
