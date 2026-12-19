<?php

declare(strict_types=1);

namespace Domain\Admissions\Command;

use Codefy\CommandBus\Command;
use Codefy\CommandBus\CommandHandler;
use Domain\Admissions\Service\AdmissionReviewStateService;

final readonly class ChangeAdmissionReviewStateCommandHandler implements CommandHandler
{
    public function __construct(private AdmissionReviewStateService $states)
    {
    }

    public function handle(ChangeAdmissionReviewStateCommand|Command $command): void
    {
        /** @var ChangeAdmissionReviewStateCommand $command */
        $this->states->commit($command->application, $command->reviewToken);
    }
}
