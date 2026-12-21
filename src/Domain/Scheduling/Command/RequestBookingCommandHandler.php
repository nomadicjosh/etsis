<?php

declare(strict_types=1);

namespace Domain\Scheduling\Command;

use Codefy\CommandBus\Command;
use Codefy\CommandBus\CommandHandler;
use Domain\Scheduling\Service\BookingService;
use Domain\Scheduling\TimeSlot;

final readonly class RequestBookingCommandHandler implements CommandHandler
{
    public function __construct(private BookingService $service)
    {
    }

    public function handle(RequestBookingCommand|Command $command): void
    {
        /** @var RequestBookingCommand $command */
        $c = $command;
        $slots = array_map(
            static fn(array $slot): TimeSlot => new TimeSlot($slot['starts_at'], $slot['ends_at']),
            $c->slots,
        );
        $this->service->request($c->room, $c->title, $slots, $c->category, $c->section, $c->id);
    }
}
