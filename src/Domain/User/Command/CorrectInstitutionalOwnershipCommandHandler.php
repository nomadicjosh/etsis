<?php

declare(strict_types=1);

namespace Domain\User\Command;

use Codefy\CommandBus\Command;
use Codefy\CommandBus\CommandHandler;
use Domain\User\Service\InstitutionalOwnershipCorrectionService;

/** The service authorizes, locks, verifies the review proof, audits and commits. */
final readonly class CorrectInstitutionalOwnershipCommandHandler implements CommandHandler
{
    public function __construct(private InstitutionalOwnershipCorrectionService $corrections)
    {
    }

    public function handle(CorrectInstitutionalOwnershipCommand|Command $command): void
    {
        /** @var CorrectInstitutionalOwnershipCommand $m */
        $m = $command;
        $this->corrections->confirm(
            $m->source,
            $m->input,
            $m->reason,
            $m->operation,
            $m->token,
        );
    }
}
