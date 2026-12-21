<?php

declare(strict_types=1);

namespace Domain\AcademicRecord\Command;

use Codefy\CommandBus\Command;
use Codefy\CommandBus\CommandHandler;
use Domain\AcademicRecord\Service\EarnedCeuService;

final readonly class DecideEarnedCeusCommandHandler implements CommandHandler
{
    public function __construct(private EarnedCeuService $service)
    {
    }

    public function handle(DecideEarnedCeusCommand|Command $command): void
    {
        /** @var DecideEarnedCeusCommand $command */
        $m = $command;
        $this->service->confirm($m->student, $m->section, $m->enrollment, $m->decision, $m->token);
    }
}
