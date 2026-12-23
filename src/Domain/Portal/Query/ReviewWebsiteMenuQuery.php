<?php

declare(strict_types=1);

namespace Domain\Portal\Query;

use Codefy\QueryBus\Query;

/** Reviews a menu publication and seals its proof; stores nothing. */
final readonly class ReviewWebsiteMenuQuery implements Query
{
    public function __construct(
        public string $slot,
        public string $revision,
    ) {
    }
}
