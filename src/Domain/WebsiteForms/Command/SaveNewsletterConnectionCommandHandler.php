<?php

declare(strict_types=1);

namespace Domain\WebsiteForms\Command;

use Codefy\CommandBus\Command;
use Codefy\CommandBus\CommandHandler;
use Domain\WebsiteForms\Service\NewsletterService;

final readonly class SaveNewsletterConnectionCommandHandler implements CommandHandler
{
    public function __construct(
        private NewsletterService $service,
    ) {
    }

    public function handle(SaveNewsletterConnectionCommand|Command $command): void
    {
        /** @var SaveNewsletterConnectionCommand $command */
        $this->service->save(
            $command->id,
            $command->name,
            $command->enabled,
            $command->settings,
            $command->version,
            $command->newId,
        );
    }
}
