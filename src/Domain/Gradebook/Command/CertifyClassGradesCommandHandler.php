<?php

declare(strict_types=1);

namespace Domain\Gradebook\Command;

use Codefy\CommandBus\Command;
use Codefy\CommandBus\CommandHandler;
use Domain\Gradebook\Service\GradeCertificationService;

final readonly class CertifyClassGradesCommandHandler implements CommandHandler
{
    public function __construct(private GradeCertificationService $certifications)
    {
    }

    public function handle(CertifyClassGradesCommand|Command $command): void
    {
        /** @var CertifyClassGradesCommand $m */
        $m = $command;
        $this->certifications->confirm(
            $m->section,
            $m->operation,
            $m->revision,
            $m->expectedVersion,
            $m->reason,
            $m->acknowledged,
            $m->token,
        );
    }
}
