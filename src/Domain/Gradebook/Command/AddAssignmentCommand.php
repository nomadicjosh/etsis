<?php

declare(strict_types=1);

namespace Domain\Gradebook\Command;

use Codefy\CommandBus\Command;
use DateTimeImmutable;
use Domain\Shared\ValueObject\EntityId;

/** Add an assignment to a section's gradebook under the given identifier. */
final readonly class AddAssignmentCommand implements Command
{
    public function __construct(
        public EntityId $id,
        public EntityId $section,
        public string $title,
        public int $possibleHundredths,
        public DateTimeImmutable $dueOn,
        public int $bonusHundredths,
    ) {
    }
}
