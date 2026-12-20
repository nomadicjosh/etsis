<?php

declare(strict_types=1);

namespace Domain\Payments\Command;

use Codefy\CommandBus\Command;
use Codefy\CommandBus\CommandHandler;
use Domain\Payments\Service\PayerSessionService;

final readonly class StartPayerCheckoutCommandHandler implements CommandHandler
{
    public function __construct(
        private PayerSessionService $sessions,
    ) {
    }

    public function handle(StartPayerCheckoutCommand|Command $command): void
    {
        /** @var StartPayerCheckoutCommand $c */
        $c = $command;
        $this->sessions->checkout($c->cookie, $c->amountMinor, $c->receipts, $c->collection);
    }
}
