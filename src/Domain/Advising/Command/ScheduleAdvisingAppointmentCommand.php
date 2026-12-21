<?php

declare(strict_types=1);

namespace Domain\Advising\Command;

use Codefy\CommandBus\Command;
use Domain\Shared\ValueObject\EntityId;

/** Schedule an advising appointment for a student. */
final readonly class ScheduleAdvisingAppointmentCommand implements Command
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
