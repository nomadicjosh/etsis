<?php

declare(strict_types=1);

namespace Domain\Reporting\Command;

use Codefy\CommandBus\Command;
use Codefy\CommandBus\CommandHandler;
use Domain\Reporting\Service\ReportRequestService;

/** The service authorizes, locks, verifies and audits. */
final readonly class ChangeReportRequestCommandHandler implements CommandHandler
{
    public function __construct(private ReportRequestService $service)
    {
    }

    public function handle(ChangeReportRequestCommand|Command $command): void
    {
        /** @var ChangeReportRequestCommand $command */
        $this->service->change($command->id, $command->operation, $command->version, $command->change);
    }
}
