<?php

declare(strict_types=1);

namespace Domain\WebsiteForms\Command;

use Codefy\CommandBus\Command;
use Codefy\CommandBus\CommandHandler;
use Domain\WebsiteForms\Service\WebsiteFormSubmissionService;

final readonly class SubmitWebsiteFormCommandHandler implements CommandHandler
{
    public function __construct(
        private WebsiteFormSubmissionService $submissions,
    ) {
    }

    public function handle(SubmitWebsiteFormCommand|Command $command): void
    {
        /** @var SubmitWebsiteFormCommand $command */
        $this->submissions->submit(
            $command->page,
            $command->form,
            $command->csrf,
            $command->ticket,
            $command->answers,
            $command->honeypot,
        );
    }
}
