<?php

declare(strict_types=1);

namespace Domain\Aid\Command;

use Codefy\CommandBus\Command;
use Codefy\CommandBus\CommandHandler;
use Domain\Aid\Service\PellPaidAllocationService;

final readonly class ConfirmPellPaidAllocationCommandHandler implements CommandHandler
{
    public function __construct(private PellPaidAllocationService $service)
    {
    }

    public function handle(ConfirmPellPaidAllocationCommand|Command $command): void
    {
        /** @var ConfirmPellPaidAllocationCommand $c */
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
