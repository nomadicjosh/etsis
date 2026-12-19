<?php

declare(strict_types=1);

namespace Domain\Admissions\Command;

use Codefy\CommandBus\Command;
use Codefy\CommandBus\CommandHandler;
use Domain\Admissions\Service\AdmissionDocumentService;

final readonly class PurgeAdmissionDocumentCommandHandler implements CommandHandler
{
    public function __construct(private AdmissionDocumentService $service)
    {
    }

    public function handle(PurgeAdmissionDocumentCommand|Command $command): void
    {
        /** @var PurgeAdmissionDocumentCommand $m */
        $m = $command;
        $this->service->purge($m->application, $m->document, $m->token);
    }
}
