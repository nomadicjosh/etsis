<?php

declare(strict_types=1);

namespace Domain\Advising\Command;

use Codefy\CommandBus\Command;
use Codefy\CommandBus\CommandHandler;
use Domain\Advising\AvailabilityPattern;
use Domain\Advising\Service\AdvisingAvailabilityService;

final readonly class CreateAvailabilitySeriesCommandHandler implements CommandHandler
{
    public function __construct(private AdvisingAvailabilityService $service)
    {
    }

    public function handle(CreateAvailabilitySeriesCommand|Command $command): void
    {
        /** @var CreateAvailabilitySeriesCommand $command */
        $c = $command;
        $this->service->createSeries(
            $c->host,
            $c->channel,
            $c->id,
            new AvailabilityPattern($c->pattern),
            $c->minutes,
            $c->message,
            $c->windows,
            $c->revision,
            $c->token,
        );
    }
}
