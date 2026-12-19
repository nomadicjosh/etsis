<?php

declare(strict_types=1);

namespace Domain\Registration\Command;

use Codefy\CommandBus\Command;
use Codefy\CommandBus\CommandHandler;
use Domain\Registration\Service\CourseDropService;

final readonly class DropCoursesCommandHandler implements CommandHandler
{
    public function __construct(private CourseDropService $service)
    {
    }

    public function handle(DropCoursesCommand|Command $command): void
    {
        /** @var DropCoursesCommand $c */
        $c = $command;
        $this->service->commitPlan($c->selection, $c->operation, $c->revision, $c->token, $c->byStaff);
    }
}
