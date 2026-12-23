<?php

declare(strict_types=1);

namespace Domain\WebsiteForms\Command;

use Codefy\CommandBus\Command;
use Domain\Shared\ValueObject\EntityId;

/** Assigns or clears the colleague for a website inquiry. */
final readonly class AssignWebsiteInquiryCommand implements Command
{
    public function __construct(
        public EntityId $id,
        public int $version,
        public int $inquiryVersion,
        public ?EntityId $user,
        public ?EntityId $person,
    ) {
    }
}
