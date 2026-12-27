<?php

declare(strict_types=1);

namespace Domain\Workspace\Command;

use Codefy\CommandBus\Command;

/** Saves the institution name against the version the administrator reviewed. */
final readonly class SaveInstitutionProfileCommand implements Command
{
    public function __construct(public int $version, public string $name)
    {
    }
}
