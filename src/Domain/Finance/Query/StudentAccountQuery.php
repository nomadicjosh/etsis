<?php

declare(strict_types=1);

namespace Domain\Finance\Query;

use Codefy\QueryBus\Query;
use Domain\Finance\ValueObject\AccountId;

/** A student account with its entries and the corrections each allows. */
final readonly class StudentAccountQuery implements Query
{
    public function __construct(
        public AccountId $account,
    ) {
    }
}
