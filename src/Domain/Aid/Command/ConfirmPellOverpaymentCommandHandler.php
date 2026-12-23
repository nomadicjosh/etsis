<?php

declare(strict_types=1);

namespace Domain\Aid\Command;

use Codefy\CommandBus\Command;
use Codefy\CommandBus\CommandHandler;
use Domain\Aid\Service\PellOverpaymentService;

final readonly class ConfirmPellOverpaymentCommandHandler implements CommandHandler
{
    public function __construct(private PellOverpaymentService $service)
    {
    }

    public function handle(ConfirmPellOverpaymentCommand|Command $command): void
    {
        /** @var ConfirmPellOverpaymentCommand $c */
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
