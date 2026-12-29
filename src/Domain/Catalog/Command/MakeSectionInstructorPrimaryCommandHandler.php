<?php

declare(strict_types=1);

namespace Domain\Catalog\Command;

use Codefy\CommandBus\Command;
use Codefy\CommandBus\CommandHandler;
use Domain\Catalog\Service\SectionInstructorService;

final readonly class MakeSectionInstructorPrimaryCommandHandler implements CommandHandler
{
    public function __construct(private SectionInstructorService $service)
    {
    }

    public function handle(MakeSectionInstructorPrimaryCommand|Command $command): void
    {
        /** @var MakeSectionInstructorPrimaryCommand $c */
        $c = $command;
        $this->service->makePrimary($c->section, $c->user, $c->revision);
    }
}
