<?php

declare(strict_types=1);

namespace Domain\Aid\Command;

use Codefy\CommandBus\Command;
use Codefy\CommandBus\CommandHandler;
use Domain\Aid\Service\PellReturnCodService;

final readonly class ConfirmPellReturnCodCommandHandler implements CommandHandler
{
    public function __construct(private PellReturnCodService $service)
    {
    }

    public function handle(ConfirmPellReturnCodCommand|Command $command): void
    {
        /** @var ConfirmPellReturnCodCommand $m */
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
