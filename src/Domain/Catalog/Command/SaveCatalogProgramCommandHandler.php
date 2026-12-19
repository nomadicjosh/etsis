<?php

declare(strict_types=1);

namespace Domain\Catalog\Command;

use Codefy\CommandBus\Command;
use Codefy\CommandBus\CommandHandler;
use Domain\Catalog\Program;
use Domain\Catalog\Service\CatalogEditor;

final readonly class SaveCatalogProgramCommandHandler implements CommandHandler
{
    public function __construct(
        private CatalogEditor $editor,
    ) {
    }

    public function handle(SaveCatalogProgramCommand|Command $command): void
    {
        /** @var SaveCatalogProgramCommand $command */
        $this->editor->program(new Program($command->id, $command->code, $command->title), $command->revision);
    }
}
