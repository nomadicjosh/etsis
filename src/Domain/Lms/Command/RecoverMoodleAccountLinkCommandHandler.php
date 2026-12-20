<?php

declare(strict_types=1);

namespace Domain\Lms\Command;

use Codefy\CommandBus\Command;
use Codefy\CommandBus\CommandHandler;
use Domain\Lms\Service\MoodleAccountReconciliationService;

final readonly class RecoverMoodleAccountLinkCommandHandler implements CommandHandler
{
    public function __construct(
        private MoodleAccountReconciliationService $reconciliation,
    ) {
    }

    public function handle(RecoverMoodleAccountLinkCommand|Command $command): void
    {
        /** @var RecoverMoodleAccountLinkCommand $command */
        $this->reconciliation->confirmRecovery($command->person, $command->token);
    }
}
