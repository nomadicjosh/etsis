<?php

declare(strict_types=1);

namespace Domain\Student\Command;

use Codefy\CommandBus\Command;
use Codefy\CommandBus\CommandHandler;
use Domain\Student\Service\StudentStandingService;

final readonly class SaveStandingDefinitionCommandHandler implements CommandHandler
{
    public function __construct(private StudentStandingService $service)
    {
    }

    public function handle(SaveStandingDefinitionCommand|Command $command): void
    {
        /** @var SaveStandingDefinitionCommand $m */
        $m = $command;
        $this->service->saveDefinition($m->definition, $m->code, $m->title, $m->active, $m->version, $m->operation);
    }
}
