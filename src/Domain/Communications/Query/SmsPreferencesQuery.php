<?php

declare(strict_types=1);

namespace Domain\Communications\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** A person's mobile text consent, with the phone masked. */
final readonly class SmsPreferencesQuery implements Query
{
    public function __construct(
        public EntityId $person,
    ) {
    }
}
