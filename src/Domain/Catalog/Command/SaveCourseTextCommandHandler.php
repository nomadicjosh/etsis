<?php

declare(strict_types=1);

namespace Domain\Catalog\Command;

use Codefy\CommandBus\Command;
use Codefy\CommandBus\CommandHandler;
use Domain\Catalog\Service\CatalogEditor;

final readonly class SaveCourseTextCommandHandler implements CommandHandler
{
    public function __construct(
        private CatalogEditor $editor,
    ) {
    }

    public function handle(SaveCourseTextCommand|Command $command): void
    {
        /** @var SaveCourseTextCommand $command */
        $this->editor->courseText($command->course, $command->text, $command->revision);
    }
}
