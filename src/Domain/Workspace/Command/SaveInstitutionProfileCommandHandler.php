<?php

declare(strict_types=1);

namespace Domain\Workspace\Command;

use Codefy\CommandBus\Command;
use Codefy\CommandBus\CommandHandler;
use Domain\Workspace\Service\InstitutionProfileService;

/** The service authorizes, validates, locks, audits and commits. */
final readonly class SaveInstitutionProfileCommandHandler implements CommandHandler
{
    public function __construct(private InstitutionProfileService $profiles)
    {
    }

    public function handle(SaveInstitutionProfileCommand|Command $command): void
    {
        /** @var SaveInstitutionProfileCommand $m */
        $m = $command;
        $this->profiles->save($m->version, $m->name);
    }
}
