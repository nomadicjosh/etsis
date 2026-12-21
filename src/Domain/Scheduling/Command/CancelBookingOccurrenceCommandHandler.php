<?php

declare(strict_types=1);

namespace Domain\Scheduling\Command;

use Codefy\CommandBus\Command;
use Codefy\CommandBus\CommandHandler;
use Domain\Scheduling\Service\BookingService;

final readonly class CancelBookingOccurrenceCommandHandler implements CommandHandler
{
    public function __construct(private BookingService $service)
    {
    }

    public function handle(CancelBookingOccurrenceCommand|Command $command): void
    {
        /** @var CancelBookingOccurrenceCommand $command */
        $c = $command;
        $this->service->cancelOccurrence($c->id, $c->occurrence, $c->version);
    }
}
