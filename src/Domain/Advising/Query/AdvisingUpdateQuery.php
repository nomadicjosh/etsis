<?php

declare(strict_types=1);

namespace Domain\Advising\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** One of the signed-in owner's advising updates. */
final readonly class AdvisingUpdateQuery implements Query
{
    public function __construct(public EntityId $notice)
    {
    }
}
