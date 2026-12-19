<?php

declare(strict_types=1);

namespace Domain\Admissions\Command;

use Codefy\CommandBus\Command;
use Codefy\CommandBus\CommandHandler;
use Domain\Admissions\Service\AdmissionCaseworkService;

final readonly class SaveCaseworkPresetCommandHandler implements CommandHandler
{
    public function __construct(private AdmissionCaseworkService $casework)
    {
    }

    public function handle(SaveCaseworkPresetCommand|Command $command): void
    {
        /** @var SaveCaseworkPresetCommand $command */
        $this->casework->savePreset($command->preset, $command->values, $command->version);
    }
}
