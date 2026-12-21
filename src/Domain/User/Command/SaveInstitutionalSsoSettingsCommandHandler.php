<?php

declare(strict_types=1);

namespace Domain\User\Command;

use Codefy\CommandBus\Command;
use Codefy\CommandBus\CommandHandler;
use Domain\User\Service\InstitutionalSsoSettingsService;

/** The service authorizes, locks, verifies the review proof, audits and commits. */
final readonly class SaveInstitutionalSsoSettingsCommandHandler implements CommandHandler
{
    public function __construct(private InstitutionalSsoSettingsService $settings)
    {
    }

    public function handle(SaveInstitutionalSsoSettingsCommand|Command $command): void
    {
        /** @var SaveInstitutionalSsoSettingsCommand $m */
        $m = $command;
        $this->settings->confirm(
            $m->provider,
            $m->version,
            $m->input,
            $m->reason,
            $m->operation,
            $m->token,
        );
    }
}
