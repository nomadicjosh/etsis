<?php

declare(strict_types=1);

namespace Domain\WebsiteForms\Command;

use Codefy\CommandBus\Command;
use Domain\Shared\ValueObject\EntityId;

/** Queues a newsletter retry for a website inquiry. */
final readonly class RetryWebsiteInquiryNewsletterCommand implements Command
{
    public function __construct(
        public EntityId $id,
        public int $version,
    ) {
    }
}
