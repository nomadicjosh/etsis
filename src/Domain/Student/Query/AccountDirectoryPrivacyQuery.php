<?php

declare(strict_types=1);

namespace Domain\Student\Query;

use Codefy\QueryBus\Query;
use Domain\Finance\ValueObject\AccountId;
use Domain\Shared\ValueObject\EntityId;

/** Read the directory privacy choice that applies to a student account. */
final readonly class AccountDirectoryPrivacyQuery implements Query
{
    public function __construct(
        public AccountId $account,
        public ?EntityId $student = null,
    ) {
    }
}
