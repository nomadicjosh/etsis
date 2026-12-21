<?php

declare(strict_types=1);

namespace Domain\Advising\Command;

use Codefy\CommandBus\Command;
use Codefy\CommandBus\CommandHandler;
use Domain\Advising\Service\AdvisingAppointmentService;

final readonly class BookAdvisingAppointmentCommandHandler implements CommandHandler
{
    public function __construct(private AdvisingAppointmentService $service)
    {
    }

    public function handle(BookAdvisingAppointmentCommand|Command $command): void
    {
        /** @var BookAdvisingAppointmentCommand $command */
        $c = $command;
        $this->service->book($c->student, $c->pursuit, $c->id, $c->window, $c->windowVersion, $c->start);
    }
}
