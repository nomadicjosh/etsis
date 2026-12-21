<?php

declare(strict_types=1);

namespace Domain\AcademicRecord\Command;

use Codefy\CommandBus\Command;
use Codefy\CommandBus\CommandHandler;
use Domain\AcademicRecord\Service\AcademicCourseService;

final readonly class CommitAcademicCourseCommandHandler implements CommandHandler
{
    public function __construct(private AcademicCourseService $courses)
    {
    }

    public function handle(CommitAcademicCourseCommand|Command $command): void
    {
        /** @var CommitAcademicCourseCommand $command */
        $c = $command;
        $this->courses->commit($c->student, $c->section, $c->token);
    }
}
