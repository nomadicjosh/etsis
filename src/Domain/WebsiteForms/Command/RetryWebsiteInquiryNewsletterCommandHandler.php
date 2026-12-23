<?php

declare(strict_types=1);

namespace Domain\WebsiteForms\Command;

use Codefy\CommandBus\Command;
use Codefy\CommandBus\CommandHandler;
use Domain\WebsiteForms\Service\WebsiteFormInboxService;

final readonly class RetryWebsiteInquiryNewsletterCommandHandler implements CommandHandler
{
    public function __construct(
        private WebsiteFormInboxService $inbox,
    ) {
    }

    public function handle(RetryWebsiteInquiryNewsletterCommand|Command $command): void
    {
        /** @var RetryWebsiteInquiryNewsletterCommand $command */
        $this->inbox->retryNewsletter(
            $command->id,
            $command->version,
        );
    }
}
