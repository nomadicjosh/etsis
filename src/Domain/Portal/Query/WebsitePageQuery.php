<?php

declare(strict_types=1);

namespace Domain\Portal\Query;

use Codefy\QueryBus\Query;

/** One website page and its publication state. */
final readonly class WebsitePageQuery implements Query
{
    public function __construct(
        public string $page,
    ) {
    }
}
