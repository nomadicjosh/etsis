<?php

declare(strict_types=1);

namespace Domain\Catalog\Command;

use Codefy\CommandBus\Command;
use Codefy\CommandBus\CommandHandler;
use Domain\Catalog\Course;
use Domain\Catalog\Service\CatalogEditor;

final readonly class SaveCatalogCourseCommandHandler implements CommandHandler
{
    public function __construct(
        private CatalogEditor $editor,
    ) {
    }

    public function handle(SaveCatalogCourseCommand|Command $command): void
    {
        /** @var SaveCatalogCourseCommand $command */
        $this->editor->course(
            new Course($command->id, $command->code, $command->title, $command->creditsMilli, $command->active),
            $command->revision,
        );
    }
}
