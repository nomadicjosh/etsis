<?php

declare(strict_types=1);

namespace Domain\WebsiteForms\Command;

use Codefy\CommandBus\Command;
use Codefy\CommandBus\CommandHandler;
use Domain\WebsiteForms\Service\WebsiteFormInboxService;

final readonly class AssignWebsiteInquiryCommandHandler implements CommandHandler
{
    public function __construct(
        private WebsiteFormInboxService $inbox,
    ) {
    }

    public function handle(AssignWebsiteInquiryCommand|Command $command): void
    {
        /** @var AssignWebsiteInquiryCommand $command */
        $this->inbox->assign(
            $command->id,
            $command->version,
            $command->inquiryVersion,
            $command->user,
            $command->person,
        );
    }
}
