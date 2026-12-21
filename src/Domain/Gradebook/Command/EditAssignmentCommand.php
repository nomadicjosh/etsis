<?php

declare(strict_types=1);

namespace Domain\Gradebook\Command;

use Codefy\CommandBus\Command;
use DateTimeImmutable;
use Domain\Shared\ValueObject\EntityId;

/** Edit a gradebook assignment at the reviewed revision. */
final readonly class EditAssignmentCommand implements Command
{
    public function __construct(
        public EntityId $id,
        public string $title,
        public int $possibleHundredths,
        public DateTimeImmutable $dueOn,
        public string $revision,
        public int $bonusHundredths,
    ) {
    }
}
