<?php

declare(strict_types=1);

namespace Domain\Portal\Command;

use Codefy\CommandBus\Command;
use Codefy\CommandBus\CommandHandler;
use Domain\Portal\Service\ProgramDiscoveryService;

/** The commit is idempotent per operation, checks the expected version and is audited. */
final readonly class PublishProgramListingCommandHandler implements CommandHandler
{
    public function __construct(
        private ProgramDiscoveryService $discovery,
    ) {
    }

    public function handle(PublishProgramListingCommand|Command $command): void
    {
        /** @var PublishProgramListingCommand $command */
        $this->discovery->commit(
            $command->program,
            $command->catalog,
            $command->visible,
            $command->expected,
            $command->operation,
            $command->revision,
            $command->token,
        );
    }
}
