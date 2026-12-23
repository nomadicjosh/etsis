<?php

declare(strict_types=1);

namespace Domain\WebsiteForms\Command;

use Codefy\CommandBus\Command;
use Codefy\CommandBus\CommandHandler;
use Domain\WebsiteForms\Service\WebsiteFormInboxService;

final readonly class ChangeWebsiteInquiryCommandHandler implements CommandHandler
{
    public function __construct(
        private WebsiteFormInboxService $inbox,
    ) {
    }

    public function handle(ChangeWebsiteInquiryCommand|Command $command): void
    {
        /** @var ChangeWebsiteInquiryCommand $command */
        $this->inbox->change(
            $command->id,
            $command->version,
            $command->action,
        );
    }
}
