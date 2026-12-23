<?php

declare(strict_types=1);

namespace Domain\Aid\Command;

use Codefy\CommandBus\Command;
use Codefy\CommandBus\CommandHandler;
use Domain\Aid\Service\PellRecipientCashService;

final readonly class ConfirmPellCashOutcomeCommandHandler implements CommandHandler
{
    public function __construct(private PellRecipientCashService $service)
    {
    }

    public function handle(ConfirmPellCashOutcomeCommand|Command $command): void
    {
        /** @var ConfirmPellCashOutcomeCommand $m */
        $m = $command;
        $this->service->confirmOutcome(
            $m->student,
            $m->year,
            $m->id,
            $m->version,
            $m->action,
            $m->reason,
            $m->operation,
            $m->token
        );
    }
}
