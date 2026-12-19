<?php

declare(strict_types=1);

namespace Domain\Registration\Command;

use Codefy\CommandBus\Command;
use Codefy\CommandBus\CommandHandler;
use Domain\Registration\Service\PrerequisitePermissionService;

final readonly class RecordPrerequisitePermissionCommandHandler implements CommandHandler
{
    public function __construct(private PrerequisitePermissionService $permissions)
    {
    }

    public function handle(RecordPrerequisitePermissionCommand|Command $command): void
    {
        /** @var RecordPrerequisitePermissionCommand $command */
        $this->permissions->commit(
            $command->student,
            $command->pursuit,
            $command->section,
            $command->stream,
            $command->operation,
            $command->approval,
            $command->revision,
            $command->reason,
            $command->reviewToken,
        );
    }
}
