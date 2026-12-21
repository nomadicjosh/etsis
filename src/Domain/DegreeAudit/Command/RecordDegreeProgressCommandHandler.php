<?php

declare(strict_types=1);

namespace Domain\DegreeAudit\Command;

use Codefy\CommandBus\Command;
use Codefy\CommandBus\CommandHandler;
use Domain\DegreeAudit\Service\DegreeProgressRecordService;

/** The service validates the review proof, appends one event per operation and verifies the projection. */
final readonly class RecordDegreeProgressCommandHandler implements CommandHandler
{
    public function __construct(private DegreeProgressRecordService $records)
    {
    }

    public function handle(RecordDegreeProgressCommand|Command $command): void
    {
        /** @var RecordDegreeProgressCommand $command */
        $this->records->confirm($command->student, $command->pursuit, $command->operation, $command->revision, $command->reason, $command->token);
    }
}
