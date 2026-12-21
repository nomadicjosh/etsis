<?php

declare(strict_types=1);

namespace Domain\Advising\Command;

use Codefy\CommandBus\Command;
use Domain\Shared\ValueObject\EntityId;

/** Book an offered advising time as the student. */
final readonly class BookAdvisingAppointmentCommand implements Command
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
