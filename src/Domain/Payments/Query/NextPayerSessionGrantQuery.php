<?php

declare(strict_types=1);

namespace Domain\Payments\Query;

use Codefy\QueryBus\Query;

/** A sealed session for the next payment once the earlier one completed; the session is never stored. */
final readonly class NextPayerSessionGrantQuery implements Query
{
    public function __construct(
        #[\SensitiveParameter] public string $cookie,
    ) {
    }
}
