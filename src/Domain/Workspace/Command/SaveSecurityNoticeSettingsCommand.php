<?php

declare(strict_types=1);

namespace Domain\Workspace\Command;

use Codefy\CommandBus\Command;

/** Saves the optional security notice switches against the version the administrator reviewed. */
final readonly class SaveSecurityNoticeSettingsCommand implements Command
{
    public function __construct(public int $version, public bool $newBrowser, public bool $signInAccess)
    {
    }
}
