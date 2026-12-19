<?php

declare(strict_types=1);

namespace Domain\Registration\Command;

use Codefy\CommandBus\Command;
use Codefy\CommandBus\CommandHandler;
use Domain\Registration\Service\SectionPublicationWorkflow;

final readonly class PublishSectionCommandHandler implements CommandHandler
{
    public function __construct(private SectionPublicationWorkflow $service)
    {
    }

    public function handle(PublishSectionCommand|Command $command): void
    {
        /** @var PublishSectionCommand $c */
        $c = $command;
        $this->service->publish($c->section, $c->token);
    }
}
