<?php

declare(strict_types=1);

namespace Domain\Advising\Command;

use Codefy\CommandBus\Command;
use Codefy\CommandBus\CommandHandler;
use Domain\Advising\Service\AdvisingUpdatesService;

/** The service authorizes the owner, locks, records the audit entry and commits. */
final readonly class MarkAdvisingUpdateReadCommandHandler implements CommandHandler
{
    public function __construct(private AdvisingUpdatesService $updates)
    {
    }

    public function handle(MarkAdvisingUpdateReadCommand|Command $command): void
    {
        /** @var MarkAdvisingUpdateReadCommand $command */
        $this->updates->read($command->notice, $command->revision);
    }
}
