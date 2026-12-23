<?php

declare(strict_types=1);

namespace Domain\WebsiteForms\Query;

use Codefy\QueryBus\Query;

/** Departments or forms an administrator may route. */
final readonly class WebsiteFormRoutingChoicesQuery implements Query
{
    public function __construct(
        public string $kind,
        public string $search,
        public ?string $after = null,
    ) {
    }
}
