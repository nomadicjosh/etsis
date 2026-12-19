<?php

declare(strict_types=1);

namespace Domain\Scheduling\Command;

use Codefy\CommandBus\Command;
use Codefy\CommandBus\CommandHandler;
use Domain\Scheduling\Service\BookingUpdatesService;

/** The service authorizes the owner, checks the notice version, records the audit entry and commits. */
final readonly class AcknowledgeBookingUpdateCommandHandler implements CommandHandler
{
    public function __construct(private BookingUpdatesService $updates)
    {
    }

    public function handle(AcknowledgeBookingUpdateCommand|Command $command): void
    {
        /** @var AcknowledgeBookingUpdateCommand $command */
        $this->updates->acknowledge($command->booking, $command->noticeVersion);
    }
}
