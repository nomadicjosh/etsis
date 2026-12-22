<?php

declare(strict_types=1);

namespace Domain\Reporting\Command;

use Codefy\CommandBus\Command;
use Codefy\CommandBus\CommandHandler;
use Domain\Reporting\Service\ReportExportService;

/** The service authorizes, locks, verifies and audits. */
final readonly class CancelReportExportCommandHandler implements CommandHandler
{
    public function __construct(private ReportExportService $service)
    {
    }

    public function handle(CancelReportExportCommand|Command $command): void
    {
        /** @var CancelReportExportCommand $command */
        $this->service->cancel($command->report, $command->export);
    }
}
