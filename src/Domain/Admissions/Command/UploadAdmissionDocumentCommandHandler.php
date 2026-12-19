<?php

declare(strict_types=1);

namespace Domain\Admissions\Command;

use Codefy\CommandBus\Command;
use Codefy\CommandBus\CommandHandler;
use Domain\Admissions\Service\AdmissionDocumentService;

final readonly class UploadAdmissionDocumentCommandHandler implements CommandHandler
{
    public function __construct(private AdmissionDocumentService $service)
    {
    }

    public function handle(UploadAdmissionDocumentCommand|Command $command): void
    {
        /** @var UploadAdmissionDocumentCommand $m */
        $m = $command;
        $this->service->upload(
            $m->application,
            $m->upload,
            $m->filename,
            $m->bytes,
            $m->staff,
            $m->visible,
        );
    }
}
