<?php

declare(strict_types=1);

namespace Domain\Finance\Command;

use Codefy\CommandBus\Command;
use Codefy\CommandBus\CommandHandler;
use Domain\Finance\Service\TermBillingService;

final readonly class RetireBillingRuleCommandHandler implements CommandHandler
{
    public function __construct(
        private TermBillingService $billing,
    ) {
    }

    public function handle(RetireBillingRuleCommand|Command $command): void
    {
        /** @var RetireBillingRuleCommand $command */
        $this->billing->retire($command->rule, $command->position, $command->reason);
    }
}
