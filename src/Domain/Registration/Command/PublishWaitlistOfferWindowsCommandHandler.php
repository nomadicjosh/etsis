<?php

declare(strict_types=1);

namespace Domain\Registration\Command;

use Codefy\CommandBus\Command;
use Codefy\CommandBus\CommandHandler;
use Domain\Registration\Waitlist\WaitlistOfferWindowService;

final readonly class PublishWaitlistOfferWindowsCommandHandler implements CommandHandler
{
    public function __construct(
        private WaitlistOfferWindowService $windows,
    ) {
    }

    public function handle(PublishWaitlistOfferWindowsCommand|Command $command): void
    {
        /** @var PublishWaitlistOfferWindowsCommand $command */
        $this->windows->publish($command->term, $command->reviewToken);
    }
}
