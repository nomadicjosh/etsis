<?php

declare(strict_types=1);

namespace Domain\Lms\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** Seal a proof for recovering a link from the original receipt; records no link. */
final readonly class MoodleAccountRecoveryReviewQuery implements Query
{
    public function __construct(
        public EntityId $person,
        #[\SensitiveParameter] public string $reason,
    ) {
    }
}
