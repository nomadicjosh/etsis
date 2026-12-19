<?php

declare(strict_types=1);

namespace Domain\Registration\Command;

use Codefy\CommandBus\Command;
use Codefy\CommandBus\CommandHandler;
use Domain\Registration\Service\SectionPublicationService;

final readonly class SelectSectionVersionCommandHandler implements CommandHandler
{
    public function __construct(private SectionPublicationService $service)
    {
    }

    public function handle(SelectSectionVersionCommand|Command $command): void
    {
        /** @var SelectSectionVersionCommand $c */
        $c = $command;
        $this->service->select($c->section, $c->token);
    }
}
