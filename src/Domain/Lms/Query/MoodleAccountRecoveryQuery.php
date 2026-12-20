<?php

declare(strict_types=1);

namespace Domain\Lms\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** The link recovery this administrator confirmed from the review; records nothing. */
final readonly class MoodleAccountRecoveryQuery implements Query
{
    public function __construct(
        public EntityId $person,
        #[\SensitiveParameter] public string $token,
    ) {
    }
}
