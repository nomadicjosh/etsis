<?php

declare(strict_types=1);

namespace Domain\Admissions\Command;

use Codefy\CommandBus\Command;
use Codefy\CommandBus\CommandHandler;
use Domain\Admissions\Service\AdmissionRetentionService;

final readonly class PublishAdmissionRetentionPolicyCommandHandler implements CommandHandler
{
    public function __construct(private AdmissionRetentionService $service)
    {
    }

    public function handle(PublishAdmissionRetentionPolicyCommand|Command $command): void
    {
        /** @var PublishAdmissionRetentionPolicyCommand $m */
        $m = $command;
        $this->service->publishPolicy($m->operation, $m->definition, $m->revision, $m->reason, $m->token);
    }
}
