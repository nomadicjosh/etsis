<?php

declare(strict_types=1);

namespace Domain\Aid\Command;

use Codefy\CommandBus\Command;
use Codefy\CommandBus\CommandHandler;
use Domain\Aid\Service\PellPostingService;

final readonly class ConfirmPellPostingCommandHandler implements CommandHandler
{
    public function __construct(private PellPostingService $service)
    {
    }

    public function handle(ConfirmPellPostingCommand|Command $command): void
    {
        /** @var ConfirmPellPostingCommand $c */
        $c = $command;
        $this->service->confirm(
            $c->student,
            $c->year,
            $c->version,
            $c->accountVersion,
            $c->input,
            $c->reason,
            $c->operation,
            $c->token,
        );
    }
}
