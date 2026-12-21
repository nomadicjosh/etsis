<?php

declare(strict_types=1);

namespace Domain\AcademicCalendar\Command;

use Codefy\CommandBus\Command;
use Domain\Shared\ValueObject\EntityId;

/** Creates a reviewed academic year and its terms under the caller’s operation id. */
final readonly class CreateAcademicYearCommand implements Command
{
    public function __construct(
        public EntityId $id,
        public EntityId $operation,
        public int $startYear,
        public array $references,
        public string $revision,
    ) {
    }
}
