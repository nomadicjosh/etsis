<?php

declare(strict_types=1);

namespace Domain\Admissions\Command;

use Codefy\CommandBus\Command;
use Codefy\CommandBus\CommandHandler;
use Domain\Admissions\Service\AdmissionRetentionService;

final readonly class ClassifyAdmissionDocumentCommandHandler implements CommandHandler
{
    public function __construct(private AdmissionRetentionService $service)
    {
    }

    public function handle(ClassifyAdmissionDocumentCommand|Command $command): void
    {
        /** @var ClassifyAdmissionDocumentCommand $m */
        $m = $command;
        $this->service->classify(
            $m->application,
            $m->document,
            $m->operation,
            $m->version,
            $m->category,
            $m->reason,
            $m->revision,
            $m->token,
        );
    }
}
