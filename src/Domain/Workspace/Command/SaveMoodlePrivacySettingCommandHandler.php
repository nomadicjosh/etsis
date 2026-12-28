<?php

declare(strict_types=1);

namespace Domain\Workspace\Command;

use Codefy\CommandBus\Command;
use Codefy\CommandBus\CommandHandler;
use Domain\Workspace\Service\InstitutionProfileService;

/** The service authorizes, locks, audits and commits. */
final readonly class SaveMoodlePrivacySettingCommandHandler implements CommandHandler
{
    public function __construct(private InstitutionProfileService $profiles)
    {
    }

    public function handle(SaveMoodlePrivacySettingCommand|Command $command): void
    {
        /** @var SaveMoodlePrivacySettingCommand $m */
        $m = $command;
        $this->profiles->saveMoodlePrivacy($m->version, $m->hideRestrictedContact);
    }
}
