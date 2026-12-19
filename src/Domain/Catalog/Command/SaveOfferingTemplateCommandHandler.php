<?php

declare(strict_types=1);

namespace Domain\Catalog\Command;

use Codefy\CommandBus\Command;
use Codefy\CommandBus\CommandHandler;
use Domain\Catalog\Service\OfferingTemplateService;

final readonly class SaveOfferingTemplateCommandHandler implements CommandHandler
{
    public function __construct(private OfferingTemplateService $service)
    {
    }

    public function handle(SaveOfferingTemplateCommand|Command $command): void
    {
        /** @var SaveOfferingTemplateCommand $c */
        $c = $command;
        $this->service->save($c->template, $c->operation, $c->version, $c->name, $c->recipe, $c->revision);
    }
}
