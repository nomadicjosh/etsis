<?php

declare(strict_types=1);

namespace Domain\WebsiteForms\Query;

use Codefy\QueryBus\Query;

/** Forms on one website page. */
final readonly class WebsiteFormRoutingFormsQuery implements Query
{
    public function __construct(
        public string $page,
    ) {
    }
}
