<?php

declare(strict_types=1);

namespace Domain\Person\Command;

use Codefy\CommandBus\Command;
use Codefy\CommandBus\CommandHandler;
use Domain\Person\Service\EducationBackgroundService;

final readonly class SaveEducationBackgroundCommandHandler implements CommandHandler
{
    public function __construct(
        private EducationBackgroundService $education,
    ) {
    }

    public function handle(SaveEducationBackgroundCommand|Command $command): void
    {
        /** @var SaveEducationBackgroundCommand $command */
        if ($command->staffPerson !== null) {
            $this->education->staffSave($command->staffPerson, $command->entries, $command->version, $command->reason);
            return;
        }
        $this->education->save($command->entries, $command->version, $command->reason, $command->expectedOwner);
    }
}
