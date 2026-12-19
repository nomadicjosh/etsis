<?php

declare(strict_types=1);

namespace Domain\Admissions\Command;

use Codefy\CommandBus\Command;
use Codefy\CommandBus\CommandHandler;
use Domain\Admissions\Service\AdmissionDocumentHoldService;

final readonly class ConfirmAdmissionDocumentHoldCommandHandler implements CommandHandler
{
    public function __construct(private AdmissionDocumentHoldService $service)
    {
    }

    public function handle(ConfirmAdmissionDocumentHoldCommand|Command $command): void
    {
        /** @var ConfirmAdmissionDocumentHoldCommand $m */
        $m = $command;
        $this->service->confirm(
            $m->application,
            $m->operation,
            $m->scope,
            $m->action,
            $m->revision,
            $m->reason,
            $m->token,
        );
    }
}
