<?php

declare(strict_types=1);

namespace Domain\Reporting\Command;

use Codefy\CommandBus\Command;
use Codefy\CommandBus\CommandHandler;
use Domain\Reporting\Service\ReportService;

/** The service authorizes, locks, verifies and audits. */
final readonly class ShareStudentReportCommandHandler implements CommandHandler
{
    public function __construct(private ReportService $service)
    {
    }

    public function handle(ShareStudentReportCommand|Command $command): void
    {
        /** @var ShareStudentReportCommand $command */
        $this->service->share($command->report, $command->user);
    }
}
