<?php

declare(strict_types=1);

namespace Domain\WebsiteForms\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** One website inquiry in the reader's scope. */
final readonly class WebsiteInquiryQuery implements Query
{
    public function __construct(
        public EntityId $id,
    ) {
    }
}
