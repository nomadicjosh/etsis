<?php

declare(strict_types=1);

namespace Domain\Aid\Command;

use Codefy\CommandBus\Command;
use Codefy\CommandBus\CommandHandler;
use Domain\Aid\Service\SapAssessmentService;

/** The service authorizes, locks, verifies and audits. */
final readonly class RecordSapAssessmentCommandHandler implements CommandHandler
{
    public function __construct(private SapAssessmentService $assessments)
    {
    }

    public function handle(RecordSapAssessmentCommand|Command $command): void
    {
        /** @var RecordSapAssessmentCommand $command */
        $this->assessments->confirm(
            $command->id,
            $command->version,
            $command->student,
            $command->input,
            $command->reason,
            $command->operation,
            $command->token,
        );
    }
}
