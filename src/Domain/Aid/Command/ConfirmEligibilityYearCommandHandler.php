<?php

declare(strict_types=1);

namespace Domain\Aid\Command;

use Codefy\CommandBus\Command;
use Codefy\CommandBus\CommandHandler;
use Domain\Aid\Service\EligibilityService;

final readonly class ConfirmEligibilityYearCommandHandler implements CommandHandler
{
    public function __construct(private EligibilityService $service)
    {
    }

    public function handle(ConfirmEligibilityYearCommand|Command $command): void
    {
        /** @var ConfirmEligibilityYearCommand $c */
        $c = $command;
        $this->service->confirmYear($c->student, $c->input, $c->reason, $c->operation, $c->token);
    }
}
