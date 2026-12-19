<?php

declare(strict_types=1);

namespace Domain\Catalog\Command;

use Codefy\CommandBus\Command;
use Codefy\CommandBus\CommandHandler;
use Domain\Catalog\Service\ProgramSpecializationService;

/** The service checks the expected revision, locks ownership references and audits the change. */
final readonly class SaveProgramSpecializationCommandHandler implements CommandHandler
{
    public function __construct(
        private ProgramSpecializationService $specializations,
    ) {
    }

    public function handle(SaveProgramSpecializationCommand|Command $command): void
    {
        /** @var SaveProgramSpecializationCommand $command */
        $this->specializations->save(
            $command->program,
            $command->id,
            $command->expectedRevision,
            $command->code,
            $command->title,
            $command->description,
            $command->active,
            $command->kind,
            $command->department,
            $command->parentMajor,
            $command->additionalDepartments,
            $command->newId,
        );
    }
}
