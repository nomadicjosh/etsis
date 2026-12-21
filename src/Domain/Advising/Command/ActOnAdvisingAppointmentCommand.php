<?php

declare(strict_types=1);

namespace Domain\Advising\Command;

use Codefy\CommandBus\Command;
use Domain\Shared\ValueObject\EntityId;

/** Cancel, reschedule or record the outcome of an advising appointment. */
final readonly class ActOnAdvisingAppointmentCommand implements Command
{
    public function __construct(
        public EntityId $student,
        public EntityId $pursuit,
        public string $channel,
        public EntityId $id,
        public EntityId $operation,
        public string $action,
        public int $version,
        public ?array $time,
        #[\SensitiveParameter] public string $message,
    ) {
    }
}
