<?php

declare(strict_types=1);

namespace Domain\Aid\Command;

use Codefy\CommandBus\Command;
use Codefy\CommandBus\CommandHandler;
use Domain\Aid\Service\AttendanceBudgetService;

final readonly class ConfirmAttendanceBudgetCommandHandler implements CommandHandler
{
    public function __construct(private AttendanceBudgetService $service)
    {
    }

    public function handle(ConfirmAttendanceBudgetCommand|Command $command): void
    {
        /** @var ConfirmAttendanceBudgetCommand $c */
        $c = $command;
        $this->service->confirm($c->id, $c->version, $c->account, $c->input, $c->reason, $c->operation, $c->token);
    }
}
