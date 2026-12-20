<?php

declare(strict_types=1);

namespace Domain\Tuition\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** One issued tuition invoice for staff or the signed-in owner. */
final readonly class TuitionInvoiceQuery implements Query
{
    public function __construct(
        public EntityId $invoice,
        public string $mode,
    ) {
    }
}
