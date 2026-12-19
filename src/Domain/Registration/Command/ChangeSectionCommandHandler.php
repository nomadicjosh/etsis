<?php

declare(strict_types=1);

namespace Domain\Registration\Command;

use Codefy\CommandBus\Command;
use Codefy\CommandBus\CommandHandler;
use Domain\Registration\Service\SectionChangeService;

final readonly class ChangeSectionCommandHandler implements CommandHandler
{
    public function __construct(private SectionChangeService $service)
    {
    }

    public function handle(ChangeSectionCommand|Command $command): void
    {
        /** @var ChangeSectionCommand $c */
        $c = $command;
        $this->service->commit($c->operation, $c->selection, $c->revision, $c->token, $c->byStaff);
    }
}
