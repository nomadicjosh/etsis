<?php

declare(strict_types=1);

namespace Domain\Registration\Command;

use Codefy\CommandBus\Command;
use Codefy\CommandBus\CommandHandler;
use Domain\Registration\Waitlist\WaitlistOfferService;

final readonly class IssueWaitlistOffersCommandHandler implements CommandHandler
{
    public function __construct(private WaitlistOfferService $offers)
    {
    }

    public function handle(IssueWaitlistOffersCommand|Command $command): void
    {
        /** @var IssueWaitlistOffersCommand $command */
        $this->offers->issue($command->section);
    }
}
