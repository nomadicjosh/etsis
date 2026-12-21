<?php

declare(strict_types=1);

namespace Domain\Student\Command;

use Codefy\CommandBus\Command;
use DateTimeImmutable;
use Domain\Shared\ValueObject\EntityId;

/** Changes the end date of a hiatus at the reviewed revision. */
final readonly class EndStudentHiatusCommand implements Command
{
    public function __construct(
        public EntityId $student,
        public EntityId $id,
        public EntityId $operation,
        public DateTimeImmutable $endsOn,
        public string $revision,
        #[\SensitiveParameter] public string $note,
    ) {
    }
}
