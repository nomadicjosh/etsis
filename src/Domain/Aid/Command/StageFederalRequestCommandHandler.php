<?php

declare(strict_types=1);

namespace Domain\Aid\Command;

use Codefy\CommandBus\Command;
use Codefy\CommandBus\CommandHandler;
use Domain\Aid\Service\FederalExchangeService;

final readonly class StageFederalRequestCommandHandler implements CommandHandler
{
    public function __construct(private FederalExchangeService $service)
    {
    }

    public function handle(StageFederalRequestCommand|Command $command): void
    {
        /** @var StageFederalRequestCommand $c */
        $c = $command;
        $this->service->stagePrepare($c->student, $c->year, $c->awardVersion, $c->facts, $c->reason, $c->file);
    }
}
