<?php

declare(strict_types=1);

namespace Domain\Finance\Query;

use Codefy\QueryBus\Query;

/** Read back an accepted opening conversion step. */
final readonly class OpeningConversionReceiptQuery implements Query
{
    public function __construct(
        #[\SensitiveParameter] public string $token,
    ) {
    }
}
