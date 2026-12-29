<?php

declare(strict_types=1);

namespace Domain\Admissions\Command;

use Codefy\CommandBus\Command;
use Codefy\CommandBus\CommandHandler;
use Domain\Admissions\Service\ApplicationAnswerCorrectionService;

final readonly class KeepAdmissionDecisionAfterCorrectionCommandHandler implements CommandHandler
{
    public function __construct(private ApplicationAnswerCorrectionService $service)
    {
    }

    public function handle(KeepAdmissionDecisionAfterCorrectionCommand|Command $command): void
    {
        /** @var KeepAdmissionDecisionAfterCorrectionCommand $command */
        $c = $command;
        $this->service->keepDecision($c->application, $c->review, $c->version, $c->reason);
    }
}
