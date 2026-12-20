<?php

declare(strict_types=1);

namespace Domain\Portal\Command;

use Codefy\CommandBus\Command;
use Codefy\CommandBus\CommandHandler;
use Domain\Portal\Service\PaymentConfirmationService;

final readonly class ReceivePaymentWebhookCommandHandler implements CommandHandler
{
    public function __construct(
        private PaymentConfirmationService $payments,
    ) {
    }

    public function handle(ReceivePaymentWebhookCommand|Command $command): void
    {
        /** @var ReceivePaymentWebhookCommand $c */
        $c = $command;
        $this->payments->receive($c->raw, $c->signature);
    }
}
