<?php

declare(strict_types=1);

namespace Domain\Advising\Command;

use Codefy\CommandBus\Command;
use Codefy\CommandBus\CommandHandler;
use Domain\Advising\Service\BookingPolicyService;

final readonly class SaveBookingPolicyCommandHandler implements CommandHandler
{
    public function __construct(private BookingPolicyService $service)
    {
    }

    public function handle(SaveBookingPolicyCommand|Command $command): void
    {
        /** @var SaveBookingPolicyCommand $command */
        $c = $command;
        $this->service->save($c->id, $c->rules, $c->version, $c->reason, $c->token);
    }
}
