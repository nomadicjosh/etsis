<?php

declare(strict_types=1);

namespace Domain\Scheduling\Command;

use Codefy\CommandBus\Command;
use Codefy\CommandBus\CommandHandler;
use Domain\Scheduling\Service\BookingService;

final readonly class CategorizeBookingCommandHandler implements CommandHandler
{
    public function __construct(private BookingService $service)
    {
    }

    public function handle(CategorizeBookingCommand|Command $command): void
    {
        /** @var CategorizeBookingCommand $command */
        $c = $command;
        $this->service->categorize($c->id, $c->category, $c->version);
    }
}
