<?php

declare(strict_types=1);

namespace Domain\Student\Command;

use Codefy\CommandBus\Command;
use Codefy\CommandBus\CommandHandler;
use Domain\Student\Service\LoadDeterminationService;

final readonly class RecordLoadDeterminationCommandHandler implements CommandHandler
{
    public function __construct(private LoadDeterminationService $determinations)
    {
    }

    public function handle(RecordLoadDeterminationCommand|Command $command): void
    {
        /** @var RecordLoadDeterminationCommand $command */
        $m = $command;
        $this->determinations->confirm(
            $m->student,
            $m->pursuit,
            $m->term,
            $m->operation,
            $m->revision,
            $m->reason,
            $m->token,
            $m->selection,
        );
    }
}
