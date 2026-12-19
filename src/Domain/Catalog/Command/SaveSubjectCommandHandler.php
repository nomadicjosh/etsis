<?php

declare(strict_types=1);

namespace Domain\Catalog\Command;

use Codefy\CommandBus\Command;
use Codefy\CommandBus\CommandHandler;
use Domain\Catalog\Service\SubjectService;

final readonly class SaveSubjectCommandHandler implements CommandHandler
{
    public function __construct(private SubjectService $subjects)
    {
    }

    public function handle(SaveSubjectCommand|Command $command): void
    {
        /** @var SaveSubjectCommand $command */
        $this->subjects->save(
            $command->id,
            $command->code,
            $command->title,
            $command->active,
            $command->revision,
            $command->newId,
        );
    }
}
