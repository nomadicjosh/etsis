<?php

declare(strict_types=1);

namespace Domain\Aid\Command;

use Codefy\CommandBus\Command;
use Codefy\CommandBus\CommandHandler;
use Domain\Aid\Service\PellPaidRevisionService;

final readonly class ConfirmPellPaidRevisionCommandHandler implements CommandHandler
{
    public function __construct(private PellPaidRevisionService $service)
    {
    }

    public function handle(ConfirmPellPaidRevisionCommand|Command $command): void
    {
        /** @var ConfirmPellPaidRevisionCommand $c */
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
