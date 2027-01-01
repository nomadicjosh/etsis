<?php

declare(strict_types=1);

namespace Domain\Workspace\Command;

use Codefy\CommandBus\Command;
use Codefy\CommandBus\CommandHandler;
use Domain\Workspace\Service\InstitutionProfileService;

/** The service authorizes, locks, audits and commits. */
final readonly class SaveEnrollmentVerificationSettingCommandHandler implements CommandHandler
{
    public function __construct(private InstitutionProfileService $profiles)
    {
    }

    public function handle(SaveEnrollmentVerificationSettingCommand|Command $command): void
    {
        /** @var SaveEnrollmentVerificationSettingCommand $m */
        $m = $command;
        $this->profiles->saveEnrollmentVerification($m->version, $m->enabled, $m->note);
    }
}
