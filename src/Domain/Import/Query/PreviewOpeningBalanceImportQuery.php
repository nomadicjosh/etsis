<?php

declare(strict_types=1);

namespace Domain\Import\Query;

use Codefy\QueryBus\Query;

/** Reviews an opening balance CSV against students, terms, accounts and worksheet totals; records nothing. */
final readonly class PreviewOpeningBalanceImportQuery implements Query
{
    public function __construct(
        #[\SensitiveParameter] public array $request,
    ) {
    }

    public function __debugInfo(): array
    {
        return ['request' => '[redacted]'];
    }
}
