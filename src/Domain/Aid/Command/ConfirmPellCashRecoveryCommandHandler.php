<?php

declare(strict_types=1);

namespace Domain\Aid\Command;

use Codefy\CommandBus\Command;
use Codefy\CommandBus\CommandHandler;
use Domain\Aid\Service\PellCashRestorationService;

final readonly class ConfirmPellCashRecoveryCommandHandler implements CommandHandler
{
    public function __construct(private PellCashRestorationService $service)
    {
    }

    public function handle(ConfirmPellCashRecoveryCommand|Command $command): void
    {
        /** @var ConfirmPellCashRecoveryCommand $m */
        $m = $command;
        $this->service->confirm(
            $m->student,
            $m->year,
            $m->id,
            $m->version,
            $m->accountVersion,
            $m->input,
            $m->reason,
            $m->operation,
            $m->token,
            $m->kind
        );
    }
}
