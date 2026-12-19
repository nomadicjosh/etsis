<?php

declare(strict_types=1);

namespace Domain\Admissions\Command;

use Codefy\CommandBus\Command;
use Codefy\CommandBus\CommandHandler;
use Domain\Admissions\Service\ApplicationFormService;

final readonly class PublishApplicationFormCommandHandler implements CommandHandler
{
    public function __construct(private ApplicationFormService $forms)
    {
    }

    public function handle(PublishApplicationFormCommand|Command $command): void
    {
        /** @var PublishApplicationFormCommand $command */
        $this->forms->publish($command->form, $command->version);
    }
}
