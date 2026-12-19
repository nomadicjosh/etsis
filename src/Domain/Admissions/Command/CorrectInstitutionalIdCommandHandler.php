<?php

declare(strict_types=1);

namespace Domain\Admissions\Command;

use Codefy\CommandBus\Command;
use Codefy\CommandBus\CommandHandler;
use Domain\Admissions\Service\AdmissionsService;

final readonly class CorrectInstitutionalIdCommandHandler implements CommandHandler
{
    public function __construct(private AdmissionsService $admissions)
    {
    }

    public function handle(CorrectInstitutionalIdCommand|Command $command): void
    {
        /** @var CorrectInstitutionalIdCommand $command */
        $this->admissions->updateInstitutionalId(
            $command->person,
            $command->institutionalId,
            $command->identityVersion,
            $command->reason,
        );
    }
}
