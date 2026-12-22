<?php

declare(strict_types=1);

namespace Domain\Reporting\Command;

use Codefy\CommandBus\Command;
use Codefy\CommandBus\CommandHandler;
use Domain\Reporting\Service\RelationalReportService;

/** The service authorizes, locks, verifies and audits. */
final readonly class ConfigureReportSettingsCommandHandler implements CommandHandler
{
    public function __construct(private RelationalReportService $service)
    {
    }

    public function handle(ConfigureReportSettingsCommand|Command $command): void
    {
        /** @var ConfigureReportSettingsCommand $command */
        $this->service->configureReport(
            $command->id,
            $command->operation,
            $command->version,
            $command->mode,
            $command->days,
        );
    }
}
