<?php

declare(strict_types=1);

namespace Domain\Workspace\Command;

use Codefy\CommandBus\Command;

/** Saves the Moodle contact privacy switch against the version the administrator reviewed. */
final readonly class SaveMoodlePrivacySettingCommand implements Command
{
    public function __construct(public int $version, public bool $hideRestrictedContact)
    {
    }
}
