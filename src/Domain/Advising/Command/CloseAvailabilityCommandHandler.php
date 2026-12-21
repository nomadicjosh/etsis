<?php

declare(strict_types=1);

namespace Domain\Advising\Command;

use Codefy\CommandBus\Command;
use Codefy\CommandBus\CommandHandler;
use Domain\Advising\Service\AdvisingAvailabilityService;

final readonly class CloseAvailabilityCommandHandler implements CommandHandler
{
    public function __construct(private AdvisingAvailabilityService $service)
    {
    }

    public function handle(CloseAvailabilityCommand|Command $command): void
    {
        /** @var CloseAvailabilityCommand $command */
        $c = $command;
        $this->service->close($c->host, $c->channel, $c->id, $c->version, $c->reason);
    }
}
