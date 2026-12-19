<?php

declare(strict_types=1);

namespace Domain\Registration\Command;

use Codefy\CommandBus\Command;
use Codefy\CommandBus\CommandHandler;
use Domain\Registration\Service\SectionContactHoursService;

final readonly class SaveSectionContactHoursCommandHandler implements CommandHandler
{
    public function __construct(private SectionContactHoursService $service)
    {
    }

    public function handle(SaveSectionContactHoursCommand|Command $command): void
    {
        /** @var SaveSectionContactHoursCommand $c */
        $c = $command;
        $this->service->save($c->section, $c->minutes, $c->version);
    }
}
