<?php

declare(strict_types=1);

namespace Domain\Aid\Command;

use Codefy\CommandBus\Command;
use Codefy\CommandBus\CommandHandler;
use Domain\Aid\Service\PellCashProgramReturnService;

final readonly class ConfirmPellCashProgramReturnCommandHandler implements CommandHandler
{
    public function __construct(private PellCashProgramReturnService $service)
    {
    }

    public function handle(ConfirmPellCashProgramReturnCommand|Command $command): void
    {
        /** @var ConfirmPellCashProgramReturnCommand $m */
        $m = $command;
        $this->service->confirm(
            $m->student,
            $m->year,
            $m->id,
            $m->version,
            $m->accountVersion,
            $m->awardVersion,
            $m->input,
            $m->reason,
            $m->operation,
            $m->token
        );
    }
}
