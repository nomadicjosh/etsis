<?php

declare(strict_types=1);

namespace Domain\Lms\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** Seal a proof for resolving a setup-email review; records nothing. */
final readonly class MoodleAccountResolutionReviewQuery implements Query
{
    public function __construct(
        public EntityId $person,
        #[\SensitiveParameter] public string $reason,
    ) {
    }
}
