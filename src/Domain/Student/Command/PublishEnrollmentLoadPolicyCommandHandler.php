<?php

declare(strict_types=1);

namespace Domain\Student\Command;

use Codefy\CommandBus\Command;
use Codefy\CommandBus\CommandHandler;
use Domain\Student\Service\EnrollmentLoadPolicyService;

final readonly class PublishEnrollmentLoadPolicyCommandHandler implements CommandHandler
{
    public function __construct(private EnrollmentLoadPolicyService $policies)
    {
    }

    public function handle(PublishEnrollmentLoadPolicyCommand|Command $command): void
    {
        /** @var PublishEnrollmentLoadPolicyCommand $command */
        $m = $command;
        $this->policies->publish($m->program, $m->operation, $m->definition, $m->revision, $m->reason, $m->token);
    }
}
