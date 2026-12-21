<?php

declare(strict_types=1);

namespace Domain\Gradebook\Command;

use Codefy\CommandBus\Command;
use Codefy\CommandBus\CommandHandler;
use Domain\Gradebook\Service\GradebookService;

final readonly class RecordAttendanceCommandHandler implements CommandHandler
{
    public function __construct(private GradebookService $gradebook)
    {
    }

    public function handle(RecordAttendanceCommand|Command $command): void
    {
        /** @var RecordAttendanceCommand $command */
        $c = $command;
        $this->gradebook->attendance($c->student, $c->section, $c->heldOn, $c->status, $c->revision, $c->enrollment);
    }
}
