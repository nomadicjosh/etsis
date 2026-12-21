<?php

declare(strict_types=1);

namespace Domain\Student\Command;

use Codefy\CommandBus\Command;
use Domain\Shared\ValueObject\DateRange;
use Domain\Shared\ValueObject\EntityId;
use Domain\Student\Enum\HiatusCode;

/** Records a hiatus for a student under the caller’s operation id. */
final readonly class CreateStudentHiatusCommand implements Command
{
    public function __construct(
        public EntityId $id,
        public EntityId $student,
        public HiatusCode $code,
        public DateRange $dates,
        #[\SensitiveParameter] public string $note,
    ) {
    }
}
