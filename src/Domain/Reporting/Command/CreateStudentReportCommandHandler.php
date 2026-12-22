<?php

declare(strict_types=1);

namespace Domain\Reporting\Command;

use Codefy\CommandBus\Command;
use Codefy\CommandBus\CommandHandler;
use Domain\Reporting\Service\ReportService;

/** The service authorizes, locks, verifies and audits. */
final readonly class CreateStudentReportCommandHandler implements CommandHandler
{
    public function __construct(private ReportService $service)
    {
    }

    public function handle(CreateStudentReportCommand|Command $command): void
    {
        /** @var CreateStudentReportCommand $command */
        $this->service->create($command->name, $command->program, $command->term, $command->active, $command->id);
    }
}
