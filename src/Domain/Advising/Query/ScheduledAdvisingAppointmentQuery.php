<?php

declare(strict_types=1);

namespace Domain\Advising\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** The result of an accepted appointment scheduling. */
final readonly class ScheduledAdvisingAppointmentQuery implements Query
{
    public function __construct(
        public EntityId $student,
        public EntityId $pursuit,
        public string $channel,
        public EntityId $id,
        public EntityId $host,
        public string $start,
        public string $end,
        public string $timezone,
        #[\SensitiveParameter] public string $message,
    ) {
    }
}
