<?php

declare(strict_types=1);

namespace Domain\Admissions\Command;

use Codefy\CommandBus\Command;
use Codefy\CommandBus\CommandHandler;
use Domain\Admissions\Service\AdmissionDecisionService;

final readonly class DecideAdmissionCommandHandler implements CommandHandler
{
    public function __construct(private AdmissionDecisionService $decisions)
    {
    }

    public function handle(DecideAdmissionCommand|Command $command): void
    {
        /** @var DecideAdmissionCommand $command */
        $this->decisions->commit($command->application, $command->reviewToken);
    }
}
