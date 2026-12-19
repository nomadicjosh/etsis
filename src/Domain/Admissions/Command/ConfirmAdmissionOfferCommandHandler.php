<?php

declare(strict_types=1);

namespace Domain\Admissions\Command;

use Codefy\CommandBus\Command;
use Codefy\CommandBus\CommandHandler;
use Domain\Admissions\Service\AdmissionOfferService;

final readonly class ConfirmAdmissionOfferCommandHandler implements CommandHandler
{
    public function __construct(private AdmissionOfferService $service)
    {
    }

    public function handle(ConfirmAdmissionOfferCommand|Command $command): void
    {
        /** @var ConfirmAdmissionOfferCommand $command */
        $c = $command;
        $this->service->commit($c->application, $c->reviewToken, $c->mine);
    }
}
