<?php

declare(strict_types=1);

namespace Domain\Advising\Command;

use Codefy\CommandBus\Command;
use Codefy\CommandBus\CommandHandler;
use Domain\Advising\Service\AdvisingAvailabilityService;

final readonly class CreateAvailabilityCommandHandler implements CommandHandler
{
    public function __construct(private AdvisingAvailabilityService $service)
    {
    }

    public function handle(CreateAvailabilityCommand|Command $command): void
    {
        /** @var CreateAvailabilityCommand $command */
        $c = $command;
        $this->service->create(
            $c->host,
            $c->channel,
            $c->id,
            $c->start,
            $c->end,
            $c->timezone,
            $c->minutes,
            $c->message,
        );
    }
}
