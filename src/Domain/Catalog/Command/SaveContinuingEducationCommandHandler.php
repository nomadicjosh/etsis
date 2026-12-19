<?php

declare(strict_types=1);

namespace Domain\Catalog\Command;

use Codefy\CommandBus\Command;
use Codefy\CommandBus\CommandHandler;
use Domain\Catalog\Service\CatalogEditor;

final readonly class SaveContinuingEducationCommandHandler implements CommandHandler
{
    public function __construct(private CatalogEditor $service)
    {
    }

    public function handle(SaveContinuingEducationCommand|Command $command): void
    {
        /** @var SaveContinuingEducationCommand $c */
        $c = $command;
        $this->service->continuingEducation($c->kind, $c->record, $c->choice, $c->revision);
    }
}
