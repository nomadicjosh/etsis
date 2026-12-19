<?php

declare(strict_types=1);

namespace Domain\Admissions\Command;

use Codefy\CommandBus\Command;
use Codefy\CommandBus\CommandHandler;
use Domain\Admissions\Service\AdmissionDocumentService;

final readonly class RescanAdmissionDocumentCommandHandler implements CommandHandler
{
    public function __construct(private AdmissionDocumentService $service)
    {
    }

    public function handle(RescanAdmissionDocumentCommand|Command $command): void
    {
        /** @var RescanAdmissionDocumentCommand $m */
        $m = $command;
        $this->service->rescan($m->application, $m->document, $m->version);
    }
}
