<?php

declare(strict_types=1);

namespace Domain\Finance\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** The next verified page of a period reconciliation (an audited read). */
final readonly class AccountingReconciliationQuery implements Query
{
    public function __construct(
        public EntityId $period,
        #[\SensitiveParameter] public ?string $continuation = null,
    ) {
    }
}
