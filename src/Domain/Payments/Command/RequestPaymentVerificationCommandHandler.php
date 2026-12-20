<?php

declare(strict_types=1);

namespace Domain\Payments\Command;

use Codefy\CommandBus\Command;
use Codefy\CommandBus\CommandHandler;
use Domain\Payments\Service\CaptureActivity;

final readonly class RequestPaymentVerificationCommandHandler implements CommandHandler
{
    public function __construct(
        private CaptureActivity $activity,
    ) {
    }

    public function handle(RequestPaymentVerificationCommand|Command $command): void
    {
        /** @var RequestPaymentVerificationCommand $c */
        $c = $command;
        $this->activity->retry($c->payment, $c->mode);
    }
}
