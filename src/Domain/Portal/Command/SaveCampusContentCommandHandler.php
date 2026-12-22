<?php

declare(strict_types=1);

namespace Domain\Portal\Command;

use Codefy\CommandBus\Command;
use Codefy\CommandBus\CommandHandler;
use Domain\Portal\Service\CampusContentService;

final readonly class SaveCampusContentCommandHandler implements CommandHandler
{
    public function __construct(
        private CampusContentService $content,
    ) {
    }

    public function handle(SaveCampusContentCommand|Command $command): void
    {
        /** @var SaveCampusContentCommand $command */
        $this->content->save(
            $command->id,
            $command->kind,
            $command->code,
            $command->title,
            $command->content,
            $command->audience,
            $command->version,
            $command->contentFormat,
            $command->audienceRoles,
            $command->audiencePrograms,
            $command->newId,
        );
    }
}
