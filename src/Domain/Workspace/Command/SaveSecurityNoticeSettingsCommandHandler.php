<?php

declare(strict_types=1);

namespace Domain\Workspace\Command;

use Codefy\CommandBus\Command;
use Codefy\CommandBus\CommandHandler;
use Domain\Workspace\Service\InstitutionProfileService;

/** The service authorizes, locks, audits and commits. */
final readonly class SaveSecurityNoticeSettingsCommandHandler implements CommandHandler
{
    public function __construct(private InstitutionProfileService $profiles)
    {
    }

    public function handle(SaveSecurityNoticeSettingsCommand|Command $command): void
    {
        /** @var SaveSecurityNoticeSettingsCommand $m */
        $m = $command;
        $this->profiles->saveNotices($m->version, $m->newBrowser, $m->signInAccess);
    }
}
