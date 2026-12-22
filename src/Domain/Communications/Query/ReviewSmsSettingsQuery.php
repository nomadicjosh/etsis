<?php

declare(strict_types=1);

namespace Domain\Communications\Query;

use Codefy\QueryBus\Query;

/** Review institutional text settings and seal a confirmation proof. */
final readonly class ReviewSmsSettingsQuery implements Query
{
    public function __construct(
        #[\SensitiveParameter] public array $input,
        public int $version,
        public bool $qualified,
    ) {
    }
}
