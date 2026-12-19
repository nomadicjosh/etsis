<?php

declare(strict_types=1);

namespace Domain\Advising\Command;

use Codefy\CommandBus\Command;
use Codefy\CommandBus\CommandHandler;
use Domain\Advising\Service\AdvisingUpdatesService;

/** The service authorizes the owner, locks, records the audit entry and commits. */
final readonly class DeleteAdvisingUpdateCommandHandler implements CommandHandler
{
    public function __construct(private AdvisingUpdatesService $updates)
    {
    }

    public function handle(DeleteAdvisingUpdateCommand|Command $command): void
    {
        /** @var DeleteAdvisingUpdateCommand $command */
        $this->updates->delete($command->notice, $command->revision);
    }
}
