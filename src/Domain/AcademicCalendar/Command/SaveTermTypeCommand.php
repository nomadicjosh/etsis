<?php

declare(strict_types=1);

namespace Domain\AcademicCalendar\Command;

use Codefy\CommandBus\Command;
use Domain\AcademicCalendar\ValueObject\TermType;

/** Saves a term type at the reviewed version. */
final readonly class SaveTermTypeCommand implements Command
{
    public function __construct(
        public TermType $type,
        public int $version,
    ) {
    }
}
