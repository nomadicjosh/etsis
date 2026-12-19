<?php

declare(strict_types=1);

namespace Domain\Catalog\Command;

use Codefy\CommandBus\Command;
use Codefy\CommandBus\CommandHandler;
use Domain\Catalog\Service\ClassificationService;

final readonly class SaveClassificationCommandHandler implements CommandHandler
{
    public function __construct(private ClassificationService $classifications)
    {
    }

    public function handle(SaveClassificationCommand|Command $command): void
    {
        /** @var SaveClassificationCommand $command */
        $this->classifications->save(
            $command->kind,
            $command->id,
            $command->code,
            $command->title,
            $command->active,
            $command->revision,
            $command->school,
            $command->newId,
        );
    }
}
