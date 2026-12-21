<?php

declare(strict_types=1);

namespace Domain\Advising\Command;

use Codefy\CommandBus\Command;
use Codefy\CommandBus\CommandHandler;
use Domain\Advising\Service\AdvisingCheckInService;

final readonly class ActOnAdvisingCheckInCommandHandler implements CommandHandler
{
    public function __construct(private AdvisingCheckInService $service)
    {
    }

    public function handle(ActOnAdvisingCheckInCommand|Command $command): void
    {
        /** @var ActOnAdvisingCheckInCommand $command */
        $c = $command;
        $this->service->act($c->student, $c->pursuit, $c->channel, $c->id, $c->action, $c->version, $c->message);
    }
}
