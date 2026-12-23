<?php

declare(strict_types=1);

namespace Domain\Portal\Query;

use Codefy\QueryBus\Query;

/** One website menu draft and its publication state. */
final readonly class WebsiteMenuQuery implements Query
{
    public function __construct(
        public string $slot,
    ) {
    }
}
