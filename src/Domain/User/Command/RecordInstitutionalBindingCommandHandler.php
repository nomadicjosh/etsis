<?php

declare(strict_types=1);

namespace Domain\User\Command;

use Codefy\CommandBus\Command;
use Codefy\CommandBus\CommandHandler;
use Domain\User\Service\InstitutionalBindingService;

/** The service authorizes, locks, verifies the review proof, audits and commits. */
final readonly class RecordInstitutionalBindingCommandHandler implements CommandHandler
{
    public function __construct(private InstitutionalBindingService $bindings)
    {
    }

    public function handle(RecordInstitutionalBindingCommand|Command $command): void
    {
        /** @var RecordInstitutionalBindingCommand $m */
        $m = $command;
        $this->bindings->confirm(
            $m->person,
            $m->version,
            $m->input,
            $m->reason,
            $m->operation,
            $m->token,
        );
    }
}
