<?php

declare(strict_types=1);

namespace Domain\Admissions\Command;

use Codefy\CommandBus\Command;
use Codefy\CommandBus\CommandHandler;
use Domain\Admissions\Service\ApplicationRevisionService;

final readonly class CommitApplicationAnswersCommandHandler implements CommandHandler
{
    public function __construct(private ApplicationRevisionService $revisions)
    {
    }

    public function handle(CommitApplicationAnswersCommand|Command $command): void
    {
        /** @var CommitApplicationAnswersCommand $command */
        $this->revisions->commit($command->application, $command->token, $command->mine);
    }
}
