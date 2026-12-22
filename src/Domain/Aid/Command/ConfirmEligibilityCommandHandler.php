<?php

declare(strict_types=1);

namespace Domain\Aid\Command;

use Codefy\CommandBus\Command;
use Codefy\CommandBus\CommandHandler;
use Domain\Aid\Service\EligibilityService;

final readonly class ConfirmEligibilityCommandHandler implements CommandHandler
{
    public function __construct(private EligibilityService $service)
    {
    }

    public function handle(ConfirmEligibilityCommand|Command $command): void
    {
        /** @var ConfirmEligibilityCommand $c */
        $c = $command;
        $this->service->confirm($c->id, $c->version, $c->student, $c->input, $c->reason, $c->operation, $c->token);
    }
}
