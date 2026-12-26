<?php

declare(strict_types=1);

namespace Domain\Person\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** Staff worklist of profile requests ready for review, newest first, before an optional reference. */
final readonly class ProfileReviewQueueQuery implements Query
{
    public function __construct(public ?EntityId $before = null)
    {
    }
}
