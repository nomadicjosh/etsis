<?php

declare(strict_types=1);

namespace Domain\Aid\Command;

use Codefy\CommandBus\Command;
use Codefy\CommandBus\CommandHandler;
use Domain\Aid\Service\FederalExchangeService;

final readonly class StageFederalResponseCommandHandler implements CommandHandler
{
    public function __construct(private FederalExchangeService $service)
    {
    }

    public function handle(StageFederalResponseCommand|Command $command): void
    {
        /** @var StageFederalResponseCommand $c */
        $c = $command;
        $this->service->stageResponse($c->file, $c->version, $c->bytes, $c->facts, $c->web, $c->response);
    }
}
