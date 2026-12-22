<?php

declare(strict_types=1);

namespace Domain\Aid\Command;

use Codefy\CommandBus\Command;
use Codefy\CommandBus\CommandHandler;
use Domain\Aid\Service\FederalExchangeService;

final readonly class ConfirmFederalFileActionCommandHandler implements CommandHandler
{
    public function __construct(private FederalExchangeService $service)
    {
    }

    public function handle(ConfirmFederalFileActionCommand|Command $command): void
    {
        /** @var ConfirmFederalFileActionCommand $c */
        $c = $command;
        $this->service->confirm($c->file, $c->version, $c->input, $c->reason, $c->operation, $c->token);
    }
}
