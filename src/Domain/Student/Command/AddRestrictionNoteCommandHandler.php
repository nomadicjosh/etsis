<?php

declare(strict_types=1);

namespace Domain\Student\Command;

use Codefy\CommandBus\Command;
use Codefy\CommandBus\CommandHandler;
use Domain\Student\Service\RestrictionService;

/** The service authorizes, locks, verifies and audits. */
final readonly class AddRestrictionNoteCommandHandler implements CommandHandler
{
    public function __construct(private RestrictionService $restrictions)
    {
    }

    public function handle(AddRestrictionNoteCommand|Command $command): void
    {
        /** @var AddRestrictionNoteCommand $command */
        $this->restrictions->appendNote($command->id, $command->operation, $command->note);
    }
}
