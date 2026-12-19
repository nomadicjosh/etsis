<?php

declare(strict_types=1);

namespace Domain\Registration\Command;

use Codefy\CommandBus\Command;

/** Save the registration timetable, corequisite and faculty policies. */
final readonly class SaveRegistrationSchedulePolicyCommand implements Command
{
    public function __construct(
        public string $mode,
        public int $revision,
        public ?array $corequisites = null,
        public ?string $facultyMode = null,
    ) {
    }
}
