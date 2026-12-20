<?php

declare(strict_types=1);

namespace Domain\Student\Command;

use Codefy\CommandBus\Command;
use Codefy\CommandBus\CommandHandler;
use Domain\Student\Service\StudentActivityService;

final readonly class DecideStudentActivityCommandHandler implements CommandHandler
{
    public function __construct(private StudentActivityService $service)
    {
    }

    public function handle(DecideStudentActivityCommand|Command $command): void
    {
        /** @var DecideStudentActivityCommand $m */
        $m = $command;
        $this->service->commit($m->student, $m->token);
    }
}
