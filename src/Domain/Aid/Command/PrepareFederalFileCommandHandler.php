<?php

declare(strict_types=1);

namespace Domain\Aid\Command;

use Codefy\CommandBus\Command;
use Codefy\CommandBus\CommandHandler;
use Domain\Aid\Service\FederalExchangeService;

final readonly class PrepareFederalFileCommandHandler implements CommandHandler
{
    public function __construct(private FederalExchangeService $service)
    {
    }

    public function handle(PrepareFederalFileCommand|Command $command): void
    {
        /** @var PrepareFederalFileCommand $c */
        $c = $command;
        $this->service->confirmPrepare(
            $c->student,
            $c->year,
            $c->awardVersion,
            $c->facts,
            $c->reason,
            $c->file,
            $c->document,
            $c->operation,
            $c->token,
        );
    }
}
