<?php

declare(strict_types=1);

namespace Domain\Admissions\Command;

use Codefy\CommandBus\Command;
use Codefy\CommandBus\CommandHandler;
use Domain\Admissions\Service\AdmissionDocumentService;

final readonly class RetainAdmissionDocumentCommandHandler implements CommandHandler
{
    public function __construct(private AdmissionDocumentService $service)
    {
    }

    public function handle(RetainAdmissionDocumentCommand|Command $command): void
    {
        /** @var RetainAdmissionDocumentCommand $m */
        $m = $command;
        $this->service->retain(
            $m->application,
            $m->document,
            $m->version,
            $m->hold,
            $m->until,
            $m->visible,
        );
    }
}
