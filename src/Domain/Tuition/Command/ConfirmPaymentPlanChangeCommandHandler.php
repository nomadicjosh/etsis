<?php

declare(strict_types=1);

namespace Domain\Tuition\Command;

use Codefy\CommandBus\Command;
use Codefy\CommandBus\CommandHandler;
use Domain\Tuition\Service\PaymentPlanService;

final readonly class ConfirmPaymentPlanChangeCommandHandler implements CommandHandler
{
    public function __construct(
        private PaymentPlanService $plans,
    ) {
    }

    public function handle(ConfirmPaymentPlanChangeCommand|Command $command): void
    {
        /** @var ConfirmPaymentPlanChangeCommand $c */
        $c = $command;
        $this->plans->confirm($c->token);
    }
}
