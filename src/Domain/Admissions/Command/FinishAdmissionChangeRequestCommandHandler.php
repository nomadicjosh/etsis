<?php

declare(strict_types=1);

namespace Domain\Admissions\Command;

use Codefy\CommandBus\Command;
use Codefy\CommandBus\CommandHandler;
use Domain\Admissions\Service\AdmissionChangeRequestService;

final readonly class FinishAdmissionChangeRequestCommandHandler implements CommandHandler
{
    public function __construct(private AdmissionChangeRequestService $service)
    {
    }

    public function handle(FinishAdmissionChangeRequestCommand|Command $command): void
    {
        /** @var FinishAdmissionChangeRequestCommand $command */
        $c = $command;
        $this->service->finish($c->application, $c->request, $c->mine, $c->version, $c->revision, $c->message);
    }
}
