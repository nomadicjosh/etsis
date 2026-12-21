<?php

declare(strict_types=1);

namespace Domain\Scheduling\Command;

use Codefy\CommandBus\Command;
use Codefy\CommandBus\CommandHandler;
use Domain\Scheduling\Service\BookingService;
use Domain\Scheduling\TimeSlot;

final readonly class ReplaceBookingOccurrenceCommandHandler implements CommandHandler
{
    public function __construct(private BookingService $service)
    {
    }

    public function handle(ReplaceBookingOccurrenceCommand|Command $command): void
    {
        /** @var ReplaceBookingOccurrenceCommand $command */
        $c = $command;
        $this->service->replaceOccurrence(
            $c->id,
            $c->occurrence,
            $c->replacement,
            $c->room,
            new TimeSlot($c->startsAt, $c->endsAt),
            $c->version,
            $c->revision,
        );
    }
}
