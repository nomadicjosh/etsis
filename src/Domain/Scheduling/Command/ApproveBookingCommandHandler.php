<?php

declare(strict_types=1);

namespace Domain\Scheduling\Command;

use Codefy\CommandBus\Command;
use Codefy\CommandBus\CommandHandler;
use Domain\Scheduling\Service\BookingService;

final readonly class ApproveBookingCommandHandler implements CommandHandler
{
    public function __construct(private BookingService $service)
    {
    }

    public function handle(ApproveBookingCommand|Command $command): void
    {
        /** @var ApproveBookingCommand $command */
        $c = $command;
        $this->service->approve($c->id, $c->version);
    }
}
