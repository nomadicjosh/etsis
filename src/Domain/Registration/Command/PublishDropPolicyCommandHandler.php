<?php

declare(strict_types=1);

namespace Domain\Registration\Command;

use Codefy\CommandBus\Command;
use Codefy\CommandBus\CommandHandler;
use Domain\Registration\Service\DropPolicyService;

final readonly class PublishDropPolicyCommandHandler implements CommandHandler
{
    public function __construct(private DropPolicyService $service)
    {
    }

    public function handle(PublishDropPolicyCommand|Command $command): void
    {
        /** @var PublishDropPolicyCommand $c */
        $c = $command;
        $this->service->commit($c->term, $c->token, $c->section);
    }
}
