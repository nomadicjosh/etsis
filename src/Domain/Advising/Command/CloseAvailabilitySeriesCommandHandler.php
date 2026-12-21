<?php

declare(strict_types=1);

namespace Domain\Advising\Command;

use Codefy\CommandBus\Command;
use Codefy\CommandBus\CommandHandler;
use Domain\Advising\Service\AdvisingAvailabilityService;

final readonly class CloseAvailabilitySeriesCommandHandler implements CommandHandler
{
    public function __construct(private AdvisingAvailabilityService $service)
    {
    }

    public function handle(CloseAvailabilitySeriesCommand|Command $command): void
    {
        /** @var CloseAvailabilitySeriesCommand $command */
        $c = $command;
        $this->service->closeSeries(
            $c->host,
            $c->channel,
            $c->id,
            $c->version,
            $c->windows,
            $c->reason,
            $c->revision,
            $c->token,
        );
    }
}
