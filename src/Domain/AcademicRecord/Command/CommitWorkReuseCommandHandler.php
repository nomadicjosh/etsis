<?php

declare(strict_types=1);

namespace Domain\AcademicRecord\Command;

use Codefy\CommandBus\Command;
use Codefy\CommandBus\CommandHandler;
use Domain\AcademicRecord\Service\WorkPursuitService;

final readonly class CommitWorkReuseCommandHandler implements CommandHandler
{
    public function __construct(private WorkPursuitService $service)
    {
    }

    public function handle(CommitWorkReuseCommand|Command $command): void
    {
        /** @var CommitWorkReuseCommand $command */
        $m = $command;
        $this->service->commitReuse($m->student, $m->token);
    }
}
