<?php

declare(strict_types=1);

namespace Domain\Payments\Command;

use Codefy\CommandBus\Command;
use Codefy\CommandBus\CommandHandler;
use Domain\Payments\Service\PayerLinkService;

final readonly class ConfirmPayerLinkCommandHandler implements CommandHandler
{
    public function __construct(
        private PayerLinkService $links,
    ) {
    }

    public function handle(ConfirmPayerLinkCommand|Command $command): void
    {
        /** @var ConfirmPayerLinkCommand $c */
        $c = $command;
        $this->links->confirm($c->token);
    }
}
