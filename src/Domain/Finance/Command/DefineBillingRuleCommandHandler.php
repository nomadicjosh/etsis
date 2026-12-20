<?php

declare(strict_types=1);

namespace Domain\Finance\Command;

use Codefy\CommandBus\Command;
use Codefy\CommandBus\CommandHandler;
use Domain\Finance\Service\TermBillingService;

final readonly class DefineBillingRuleCommandHandler implements CommandHandler
{
    public function __construct(
        private TermBillingService $billing,
    ) {
    }

    public function handle(DefineBillingRuleCommand|Command $command): void
    {
        /** @var DefineBillingRuleCommand $command */
        $this->billing->define(
            $command->operation,
            $command->term,
            $command->program,
            $command->name,
            $command->kind,
            $command->amount,
            $command->reason,
            $command->basis,
        );
    }
}
