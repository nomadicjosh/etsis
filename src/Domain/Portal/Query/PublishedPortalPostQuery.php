<?php

declare(strict_types=1);

namespace Domain\Portal\Query;

use Codefy\QueryBus\Query;

/** A published portal post visible to the signed-in member, with sanitized markup. */
final readonly class PublishedPortalPostQuery implements Query
{
    public function __construct(
        public string $code,
    ) {
    }
}
