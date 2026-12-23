<?php

declare(strict_types=1);

namespace Domain\WebsiteForms\Command;

use Codefy\CommandBus\Command;
use Domain\Shared\ValueObject\EntityId;

/** Closes, reopens or deletes a website inquiry. */
final readonly class ChangeWebsiteInquiryCommand implements Command
{
    public function __construct(
        public EntityId $id,
        public int $version,
        public string $action,
    ) {
    }
}
