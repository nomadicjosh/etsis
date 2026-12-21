<?php

declare(strict_types=1);

namespace Domain\AcademicRecord\Command;

use Codefy\CommandBus\Command;
use Codefy\CommandBus\CommandHandler;
use Domain\AcademicRecord\Service\WorkPursuitService;

final readonly class CommitWorkPursuitCommandHandler implements CommandHandler
{
    public function __construct(private WorkPursuitService $service)
    {
    }

    public function handle(CommitWorkPursuitCommand|Command $command): void
    {
        /** @var CommitWorkPursuitCommand $command */
        $m = $command;
        $this->service->commit($m->student, $m->credit, $m->token);
    }
}
