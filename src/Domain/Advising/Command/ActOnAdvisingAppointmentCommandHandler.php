<?php

declare(strict_types=1);

namespace Domain\Advising\Command;

use Codefy\CommandBus\Command;
use Codefy\CommandBus\CommandHandler;
use Domain\Advising\AppointmentTime;
use Domain\Advising\Service\AdvisingAppointmentService;

final readonly class ActOnAdvisingAppointmentCommandHandler implements CommandHandler
{
    public function __construct(private AdvisingAppointmentService $service)
    {
    }

    public function handle(ActOnAdvisingAppointmentCommand|Command $command): void
    {
        /** @var ActOnAdvisingAppointmentCommand $command */
        $c = $command;
        $t = $c->time;
        $time = $t === null ? null : new AppointmentTime($t['start'], $t['end'], $t['timezone']);
        $this->service->act(
            $c->student,
            $c->pursuit,
            $c->channel,
            $c->id,
            $c->operation,
            $c->action,
            $c->version,
            $time,
            $c->message,
        );
    }
}
