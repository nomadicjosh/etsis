<?php

declare(strict_types=1);

namespace Domain\Aid\Command;

use Codefy\CommandBus\Command;
use Codefy\CommandBus\CommandHandler;
use Domain\Aid\Service\PellAwardService;

final readonly class ConfirmPellAwardCommandHandler implements CommandHandler
{
    public function __construct(private PellAwardService $service)
    {
    }

    public function handle(ConfirmPellAwardCommand|Command $command): void
    {
        /** @var ConfirmPellAwardCommand $c */
        $c = $command;
        $this->service->confirm(
            $c->student,
            $c->year,
            $c->version,
            $c->input,
            $c->reason,
            $c->operation,
            $c->token,
        );
    }
}
