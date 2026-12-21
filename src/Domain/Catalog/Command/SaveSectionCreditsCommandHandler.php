<?php

declare(strict_types=1);

namespace Domain\Catalog\Command;

use Codefy\CommandBus\Command;
use Codefy\CommandBus\CommandHandler;
use Domain\Catalog\Service\CatalogEditor;

final readonly class SaveSectionCreditsCommandHandler implements CommandHandler
{
    public function __construct(private CatalogEditor $editor)
    {
    }

    public function handle(SaveSectionCreditsCommand|Command $command): void
    {
        /** @var SaveSectionCreditsCommand $command */
        $this->editor->sectionCredits(
            $command->section,
            $command->creditsMilli,
            $command->revision,
            $command->studentSelectable,
        );
    }
}
