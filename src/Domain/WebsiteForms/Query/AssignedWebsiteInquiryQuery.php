<?php

declare(strict_types=1);

namespace Domain\WebsiteForms\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** Reads back an accepted inquiry assignment; records nothing. */
final readonly class AssignedWebsiteInquiryQuery implements Query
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
