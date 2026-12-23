<?php

declare(strict_types=1);

namespace Domain\HumanResources\Command;

use Codefy\CommandBus\Command;
use Codefy\CommandBus\CommandHandler;
use Domain\HumanResources\Service\TimeApprovalPolicyService;

final readonly class PublishTimePolicyCommandHandler implements CommandHandler
{
    public function __construct(
        private TimeApprovalPolicyService $service,
    ) {
    }

    public function handle(PublishTimePolicyCommand|Command $command): void
    {
        /** @var PublishTimePolicyCommand $command */
        $this->service->publish(
            $command->operation,
            $command->rules,
            $command->version,
            $command->reason,
            $command->token
        );
    }
}
