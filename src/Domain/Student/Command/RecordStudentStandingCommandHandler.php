<?php

declare(strict_types=1);

namespace Domain\Student\Command;

use Codefy\CommandBus\Command;
use Codefy\CommandBus\CommandHandler;
use Domain\Student\Service\StudentStandingService;

final readonly class RecordStudentStandingCommandHandler implements CommandHandler
{
    public function __construct(private StudentStandingService $service)
    {
    }

    public function handle(RecordStudentStandingCommand|Command $command): void
    {
        /** @var RecordStudentStandingCommand $m */
        $m = $command;
        $this->service->commit(
            $m->student,
            $m->pursuit,
            $m->operation,
            $m->rows,
            $m->revision,
            $m->reason,
            $m->token,
            $m->historicalEvidence,
            $m->proposal,
        );
    }
}
