<?php

declare(strict_types=1);

namespace Domain\Catalog\Command;

use Codefy\CommandBus\Command;
use Codefy\CommandBus\CommandHandler;
use Domain\Catalog\Service\SectionInstructorService;

final readonly class RemoveSectionInstructorCommandHandler implements CommandHandler
{
    public function __construct(private SectionInstructorService $service)
    {
    }

    public function handle(RemoveSectionInstructorCommand|Command $command): void
    {
        /** @var RemoveSectionInstructorCommand $c */
        $c = $command;
        $this->service->remove($c->section, $c->user, $c->revision);
    }
}
