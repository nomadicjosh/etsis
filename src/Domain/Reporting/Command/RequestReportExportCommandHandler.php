<?php

declare(strict_types=1);

namespace Domain\Reporting\Command;

use Codefy\CommandBus\Command;
use Codefy\CommandBus\CommandHandler;
use Domain\Reporting\Service\ReportExportService;

/** The service authorizes, locks, verifies and audits. */
final readonly class RequestReportExportCommandHandler implements CommandHandler
{
    public function __construct(private ReportExportService $service)
    {
    }

    public function handle(RequestReportExportCommand|Command $command): void
    {
        /** @var RequestReportExportCommand $command */
        $this->service->request($command->report, $command->operation, $command->version);
    }
}
