<?php

declare(strict_types=1);

namespace Domain\Registration\Command;

use Codefy\CommandBus\Command;
use Codefy\CommandBus\CommandHandler;
use Domain\Registration\Service\GraduateRegistrationPolicyService;

/** Publication is idempotent per publication id, appends one event at the expected version and is audited. */
final readonly class PublishGraduatePolicyCommandHandler implements CommandHandler
{
    public function __construct(
        private GraduateRegistrationPolicyService $policy,
    ) {
    }

    public function handle(PublishGraduatePolicyCommand|Command $command): void
    {
        /** @var PublishGraduatePolicyCommand $command */
        $this->policy->publish(
            $command->publication,
            $command->rules,
            $command->version,
            $command->reason,
            $command->token,
        );
    }
}
