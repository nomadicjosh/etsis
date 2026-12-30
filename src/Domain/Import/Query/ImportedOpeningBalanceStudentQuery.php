<?php

declare(strict_types=1);

namespace Domain\Import\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** One student's unverified imported opening balances with current account balances. */
final readonly class ImportedOpeningBalanceStudentQuery implements Query
{
    public function __construct(
        public EntityId $student,
        public ?EntityId $job = null,
    ) {
    }
}
