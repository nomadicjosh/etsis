<?php

declare(strict_types=1);

namespace Domain\Workspace\Command;

use Codefy\CommandBus\Command;

/** Saves the enrollment verification switch and letter note against the version the administrator reviewed. */
final readonly class SaveEnrollmentVerificationSettingCommand implements Command
{
    public function __construct(public int $version, public bool $enabled, public string $note)
    {
    }
}
