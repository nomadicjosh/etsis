<?php

declare(strict_types=1);

namespace Domain\Catalog\Command;

use Codefy\CommandBus\Command;
use Codefy\CommandBus\CommandHandler;
use Domain\Catalog\Service\ProgramPublicationService;

/** Publication is idempotent per reviewed operation, appends one event at the expected version and is never edited. */
final readonly class PublishProgramCommandHandler implements CommandHandler
{
    public function __construct(
        private ProgramPublicationService $programs,
    ) {
    }

    public function handle(PublishProgramCommand|Command $command): void
    {
        /** @var PublishProgramCommand $command */
        $this->programs->publish($command->program, $command->token);
    }
}
