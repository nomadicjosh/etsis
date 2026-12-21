<?php

declare(strict_types=1);

namespace Domain\Advising\Command;

use Codefy\CommandBus\Command;
use Codefy\CommandBus\CommandHandler;
use Domain\Advising\Service\AdvisingAppointmentService;

final readonly class ScheduleAdvisingAppointmentCommandHandler implements CommandHandler
{
    public function __construct(private AdvisingAppointmentService $service)
    {
    }

    public function handle(ScheduleAdvisingAppointmentCommand|Command $command): void
    {
        /** @var ScheduleAdvisingAppointmentCommand $command */
        $c = $command;
        $this->service->schedule(
            $c->student,
            $c->pursuit,
            $c->channel,
            $c->id,
            $c->host,
            $c->start,
            $c->end,
            $c->timezone,
            $c->message,
        );
    }
}
