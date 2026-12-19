<?php

declare(strict_types=1);

namespace Domain\Person\Command;

use Codefy\CommandBus\Command;
use Codefy\CommandBus\CommandHandler;
use Domain\Person\Service\PersonSsnService;

final readonly class RecordPersonSsnCommandHandler implements CommandHandler
{
    public function __construct(
        private PersonSsnService $ssn,
    ) {
    }

    public function handle(RecordPersonSsnCommand|Command $command): void
    {
        /** @var RecordPersonSsnCommand $command */
        $this->ssn->confirm(
            $command->person,
            $command->operation,
            $command->version,
            $command->number,
            $command->reason,
            $command->reviewToken,
        );
    }
}
