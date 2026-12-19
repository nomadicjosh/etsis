<?php

declare(strict_types=1);

namespace Domain\Admissions\Command;

use Codefy\CommandBus\Command;
use Codefy\CommandBus\CommandHandler;
use Domain\Admissions\Service\AdmissionChangeRequestService;

final readonly class RequestAdmissionChangeCommandHandler implements CommandHandler
{
    public function __construct(private AdmissionChangeRequestService $service)
    {
    }

    public function handle(RequestAdmissionChangeCommand|Command $command): void
    {
        /** @var RequestAdmissionChangeCommand $command */
        $c = $command;
        $this->service->request($c->application, $c->request, $c->area, $c->message, $c->revision);
    }
}
