<?php

declare(strict_types=1);

namespace Domain\Advising\Command;

use Codefy\CommandBus\Command;
use Codefy\CommandBus\CommandHandler;
use Domain\Advising\Service\AdvisorService;

final readonly class AssignStudentAdvisorsCommandHandler implements CommandHandler
{
    public function __construct(private AdvisorService $service)
    {
    }

    public function handle(AssignStudentAdvisorsCommand|Command $command): void
    {
        /** @var AssignStudentAdvisorsCommand $command */
        $c = $command;
        $this->service->commit(
            $c->student,
            $c->pursuit,
            $c->operation,
            $c->rows,
            $c->revision,
            $c->reason,
            $c->token,
        );
    }
}
