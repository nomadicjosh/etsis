<?php

declare(strict_types=1);

namespace Domain\Catalog\Command;

use Codefy\CommandBus\Command;
use Codefy\CommandBus\CommandHandler;
use Domain\Catalog\Service\SectionInstructorService;

final readonly class AddSectionInstructorCommandHandler implements CommandHandler
{
    public function __construct(private SectionInstructorService $service)
    {
    }

    public function handle(AddSectionInstructorCommand|Command $command): void
    {
        /** @var AddSectionInstructorCommand $c */
        $c = $command;
        $this->service->add($c->section, $c->user, $c->revision);
    }
}
