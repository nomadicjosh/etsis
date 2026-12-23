<?php

declare(strict_types=1);

namespace Domain\Aid\Command;

use Codefy\CommandBus\Command;
use Codefy\CommandBus\CommandHandler;
use Domain\Aid\Service\PellReturnBankService;

final readonly class ConfirmPellReturnBankCommandHandler implements CommandHandler
{
    public function __construct(private PellReturnBankService $service)
    {
    }

    public function handle(ConfirmPellReturnBankCommand|Command $command): void
    {
        /** @var ConfirmPellReturnBankCommand $m */
        $m = $command;
        $this->service->confirm(
            $m->student,
            $m->year,
            $m->payment,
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
