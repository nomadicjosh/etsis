<?php

declare(strict_types=1);

namespace Domain\Aid\Command;

use Codefy\CommandBus\Command;
use Codefy\CommandBus\CommandHandler;
use Domain\Aid\Service\AidService;

final readonly class ConfirmAidReviewCommandHandler implements CommandHandler
{
    public function __construct(private AidService $service)
    {
    }

    public function handle(ConfirmAidReviewCommand|Command $command): void
    {
        /** @var ConfirmAidReviewCommand $c */
        $c = $command;
        $this->service->confirm($c->token, $c->mode);
    }
}
