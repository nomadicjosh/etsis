<?php

declare(strict_types=1);

namespace Domain\AcademicRecord\Command;

use Codefy\CommandBus\Command;

/** Save the grade-change policy at its current revision. */
final readonly class SaveGradeChangePolicyCommand implements Command
{
    public function __construct(
        public string $mode,
        public int $revision,
    ) {
    }
}
