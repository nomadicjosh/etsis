<?php

declare(strict_types=1);

namespace Domain\Payments\Command;

use Codefy\CommandBus\Command;
use Codefy\CommandBus\CommandHandler;
use Domain\Payments\Service\PaymentReceiptService;

final readonly class ResendPaymentReceiptCommandHandler implements CommandHandler
{
    public function __construct(
        private PaymentReceiptService $receipts,
    ) {
    }

    public function handle(ResendPaymentReceiptCommand|Command $command): void
    {
        /** @var ResendPaymentReceiptCommand $c */
        $c = $command;
        $this->receipts->confirmResend($c->token);
    }
}
