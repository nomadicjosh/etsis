<?php

declare(strict_types=1);

namespace Domain\Reporting\Command;

use Codefy\CommandBus\Command;
use Codefy\CommandBus\CommandHandler;
use Domain\Reporting\Service\ReportRequestService;

/** The service authorizes, locks, verifies and audits. */
final readonly class CreateReportRequestCommandHandler implements CommandHandler
{
    public function __construct(private ReportRequestService $service)
    {
    }

    public function handle(CreateReportRequestCommand|Command $command): void
    {
        /** @var CreateReportRequestCommand $command */
        $this->service->create($command->id, $command->brief);
    }
}
