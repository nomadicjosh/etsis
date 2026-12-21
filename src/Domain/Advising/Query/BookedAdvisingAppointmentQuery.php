<?php

declare(strict_types=1);

namespace Domain\Advising\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** The result of an accepted self-booking. */
final readonly class BookedAdvisingAppointmentQuery implements Query
{
    public function __construct(
        public EntityId $student,
        public EntityId $pursuit,
        public EntityId $id,
        public EntityId $window,
        public int $windowVersion,
        public string $start,
    ) {
    }
}
