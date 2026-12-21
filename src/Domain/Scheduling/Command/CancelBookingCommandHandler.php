<?php

declare(strict_types=1);

namespace Domain\Scheduling\Command;

use Codefy\CommandBus\Command;
use Codefy\CommandBus\CommandHandler;
use Domain\Scheduling\Service\BookingService;

final readonly class CancelBookingCommandHandler implements CommandHandler
{
    public function __construct(private BookingService $service)
    {
    }

    public function handle(CancelBookingCommand|Command $command): void
    {
        /** @var CancelBookingCommand $command */
        $c = $command;
        $this->service->cancel($c->id, $c->version);
    }
}
