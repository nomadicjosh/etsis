<?php

declare(strict_types=1);

namespace Domain\Reporting\Command;

use Codefy\CommandBus\Command;
use Codefy\CommandBus\CommandHandler;
use Domain\Reporting\Service\RelationalReportService;

/** The service authorizes, locks, verifies and audits. */
final readonly class SaveRelationalReportCommandHandler implements CommandHandler
{
    public function __construct(private RelationalReportService $service)
    {
    }

    public function handle(SaveRelationalReportCommand|Command $command): void
    {
        /** @var SaveRelationalReportCommand $command */
        $this->service->save(
            $command->id,
            $command->operation,
            $command->version,
            $command->name,
            $command->definition,
        );
    }
}
