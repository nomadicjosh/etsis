<?php

declare(strict_types=1);

namespace Domain\Portal\Query;

use Codefy\QueryBus\Query;

/** One page of the website page directory. */
final readonly class WebsitePagesQuery implements Query
{
    public function __construct(
        public ?string $after = null,
    ) {
    }
}
