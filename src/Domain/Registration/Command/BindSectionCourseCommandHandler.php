<?php

declare(strict_types=1);

namespace Domain\Registration\Command;

use Codefy\CommandBus\Command;
use Codefy\CommandBus\CommandHandler;
use Domain\Registration\Service\SectionCourseBindingService;

final readonly class BindSectionCourseCommandHandler implements CommandHandler
{
    public function __construct(private SectionCourseBindingService $service)
    {
    }

    public function handle(BindSectionCourseCommand|Command $command): void
    {
        /** @var BindSectionCourseCommand $c */
        $c = $command;
        $this->service->commit($c->section, $c->token);
    }
}
