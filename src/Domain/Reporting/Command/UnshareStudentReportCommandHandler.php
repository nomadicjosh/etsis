<?php

declare(strict_types=1);

namespace Domain\Reporting\Command;

use Codefy\CommandBus\Command;
use Codefy\CommandBus\CommandHandler;
use Domain\Reporting\Service\ReportService;

/** The service authorizes, locks, verifies and audits. */
final readonly class UnshareStudentReportCommandHandler implements CommandHandler
{
    public function __construct(private ReportService $service)
    {
    }

    public function handle(UnshareStudentReportCommand|Command $command): void
    {
        /** @var UnshareStudentReportCommand $command */
        $this->service->unshare($command->report, $command->user);
    }
}
