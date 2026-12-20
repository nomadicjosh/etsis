<?php

declare(strict_types=1);

namespace Domain\Tuition\Command;

use Codefy\CommandBus\Command;
use Codefy\CommandBus\CommandHandler;
use Domain\Tuition\Service\PaymentPlanService;

final readonly class SubmitPaymentPlanRequestCommandHandler implements CommandHandler
{
    public function __construct(
        private PaymentPlanService $plans,
    ) {
    }

    public function handle(SubmitPaymentPlanRequestCommand|Command $command): void
    {
        /** @var SubmitPaymentPlanRequestCommand $c */
        $c = $command;
        $this->plans->submitRequest(
            $c->bill,
            $c->operation,
            $c->version,
            $c->installmentCount,
            $c->firstDueOn,
            $c->note,
        );
    }
}
