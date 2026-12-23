<?php

declare(strict_types=1);

namespace Domain\WebsiteForms\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** Eligible assignees for a website inquiry. */
final readonly class WebsiteInquiryAssigneesQuery implements Query
{
    public function __construct(
        public EntityId $id,
        public string $search = '',
        public ?EntityId $after = null,
    ) {
    }
}
