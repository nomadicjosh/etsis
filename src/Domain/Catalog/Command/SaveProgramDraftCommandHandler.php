<?php

declare(strict_types=1);

namespace Domain\Catalog\Command;

use Codefy\CommandBus\Command;
use Codefy\CommandBus\CommandHandler;
use Domain\Catalog\Service\ProgramPublicationService;

/** The service locks the program and its references and rejects a stale revision; drafts are working data. */
final readonly class SaveProgramDraftCommandHandler implements CommandHandler
{
    public function __construct(
        private ProgramPublicationService $programs,
    ) {
    }

    public function handle(SaveProgramDraftCommand|Command $command): void
    {
        /** @var SaveProgramDraftCommand $command */
        $this->programs->save(
            $command->program,
            $command->code,
            $command->title,
            $command->description,
            $command->department,
            $command->academicLevel,
            $command->award,
            $command->revision,
            school: $command->school,
            fieldOfStudy: $command->fieldOfStudy,
            campus: $command->campus,
            additionalCampuses: $command->additionalCampuses,
            additionalDepartments: $command->additionalDepartments,
        );
    }
}
