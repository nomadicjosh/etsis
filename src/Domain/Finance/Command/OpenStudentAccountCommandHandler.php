<?php

declare(strict_types=1);

namespace Domain\Finance\Command;

use Codefy\CommandBus\Command;
use Codefy\CommandBus\CommandHandler;
use Domain\Finance\Service\StudentAccountService;

final readonly class OpenStudentAccountCommandHandler implements CommandHandler
{
    public function __construct(
        private StudentAccountService $accounts,
    ) {
    }

    public function handle(OpenStudentAccountCommand|Command $command): void
    {
        /** @var OpenStudentAccountCommand $command */
        $this->accounts->open($command->student, $command->term, $command->currency, $command->id);
    }
}
