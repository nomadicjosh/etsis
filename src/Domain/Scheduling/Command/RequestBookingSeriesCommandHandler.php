<?php

declare(strict_types=1);

namespace Domain\Scheduling\Command;

use Codefy\CommandBus\Command;
use Codefy\CommandBus\CommandHandler;
use Domain\Scheduling\BookingPattern;
use Domain\Scheduling\Service\BookingService;

final readonly class RequestBookingSeriesCommandHandler implements CommandHandler
{
    public function __construct(private BookingService $service)
    {
    }

    public function handle(RequestBookingSeriesCommand|Command $command): void
    {
        /** @var RequestBookingSeriesCommand $command */
        $c = $command;
        $this->service->requestSeries(
            $c->id,
            $c->room,
            $c->title,
            new BookingPattern(...$c->pattern),
            $c->revision,
            $c->category,
            $c->section,
        );
    }
}
