<?php

declare(strict_types=1);

namespace Domain\Aid\Command;

use Codefy\CommandBus\Command;
use Codefy\CommandBus\CommandHandler;
use Domain\Aid\Service\PellInstitutionSettingsService;

final readonly class ConfirmPellSettingsCommandHandler implements CommandHandler
{
    public function __construct(private PellInstitutionSettingsService $service)
    {
    }

    public function handle(ConfirmPellSettingsCommand|Command $command): void
    {
        /** @var ConfirmPellSettingsCommand $c */
        $c = $command;
        $this->service->confirm(
            $c->year,
            $c->version,
            $c->input,
            $c->reason,
            $c->operation,
            $c->token,
        );
    }
}
