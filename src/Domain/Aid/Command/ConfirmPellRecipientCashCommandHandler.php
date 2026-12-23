<?php

declare(strict_types=1);

namespace Domain\Aid\Command;

use Codefy\CommandBus\Command;
use Codefy\CommandBus\CommandHandler;
use Domain\Aid\Service\PellRecipientCashService;

final readonly class ConfirmPellRecipientCashCommandHandler implements CommandHandler
{
    public function __construct(private PellRecipientCashService $service)
    {
    }

    public function handle(ConfirmPellRecipientCashCommand|Command $command): void
    {
        /** @var ConfirmPellRecipientCashCommand $m */
        $m = $command;
        $this->service->confirm(
            $m->student,
            $m->year,
            $m->version,
            $m->accountVersion,
            $m->input,
            $m->reason,
            $m->operation,
            $m->token
        );
    }
}
