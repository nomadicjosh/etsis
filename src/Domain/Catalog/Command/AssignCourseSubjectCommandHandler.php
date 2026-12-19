<?php

declare(strict_types=1);

namespace Domain\Catalog\Command;

use Codefy\CommandBus\Command;
use Codefy\CommandBus\CommandHandler;
use Domain\Catalog\Service\SubjectService;

final readonly class AssignCourseSubjectCommandHandler implements CommandHandler
{
    public function __construct(private SubjectService $subjects)
    {
    }

    public function handle(AssignCourseSubjectCommand|Command $command): void
    {
        /** @var AssignCourseSubjectCommand $command */
        $this->subjects->assign($command->course, $command->subject, $command->revision);
    }
}
