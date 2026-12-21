<?php

declare(strict_types=1);

namespace Domain\Advising\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** Advising appointments on a calendar (an audited read). */
final readonly class AdvisingAppointmentCalendarQuery implements Query
{
    public function __construct(
        public string $channel,
        public ?EntityId $student,
        public ?EntityId $pursuit,
        public ?string $date,
        public string $view,
        public bool $cancelled,
    ) {
    }
}
