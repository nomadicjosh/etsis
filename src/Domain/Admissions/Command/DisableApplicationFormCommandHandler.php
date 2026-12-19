<?php

declare(strict_types=1);

namespace Domain\Admissions\Command;

use Codefy\CommandBus\Command;
use Codefy\CommandBus\CommandHandler;
use Domain\Admissions\Service\ApplicationFormService;

final readonly class DisableApplicationFormCommandHandler implements CommandHandler
{
    public function __construct(private ApplicationFormService $forms)
    {
    }

    public function handle(DisableApplicationFormCommand|Command $command): void
    {
        /** @var DisableApplicationFormCommand $command */
        $this->forms->disable($command->target, $command->form, $command->academicLevel);
    }
}
