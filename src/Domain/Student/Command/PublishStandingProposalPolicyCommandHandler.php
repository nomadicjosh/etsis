<?php

declare(strict_types=1);

namespace Domain\Student\Command;

use Codefy\CommandBus\Command;
use Codefy\CommandBus\CommandHandler;
use Domain\Student\Service\StandingProposalPolicyService;

/** The service authorizes, locks, verifies and audits. */
final readonly class PublishStandingProposalPolicyCommandHandler implements CommandHandler
{
    public function __construct(private StandingProposalPolicyService $policies)
    {
    }

    public function handle(PublishStandingProposalPolicyCommand|Command $command): void
    {
        /** @var PublishStandingProposalPolicyCommand $command */
        $this->policies->publish(
            $command->publication,
            $command->rules,
            $command->version,
            $command->reason,
            $command->reviewToken,
        );
    }
}
