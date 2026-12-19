<?php

declare(strict_types=1);

namespace Domain\Portal\Query;

use Codefy\QueryBus\Query;

/** One public news article by its code. */
final readonly class PublicArticleQuery implements Query
{
    public function __construct(
        public string $code,
    ) {
    }
}
