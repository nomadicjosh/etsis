<?php

declare(strict_types=1);

namespace Domain\Registration\Command;

use Codefy\CommandBus\Command;
use Codefy\CommandBus\CommandHandler;
use Domain\Registration\Service\EnrollmentReinstatementService;

final readonly class ReinstateEnrollmentCommandHandler implements CommandHandler
{
    public function __construct(private EnrollmentReinstatementService $reinstatements)
    {
    }

    public function handle(ReinstateEnrollmentCommand|Command $command): void
    {
        /** @var ReinstateEnrollmentCommand $command */
        $m = $command;
        $this->reinstatements->confirm(
            $m->student,
            $m->section,
            $m->enrollment,
            $m->operation,
            $m->revision,
            $m->reason,
            $m->token,
        );
    }
}
