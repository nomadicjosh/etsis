<?php

declare(strict_types=1);

namespace Domain\Admissions\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** One checklist preset. */
final readonly class CaseworkPresetQuery implements Query
{
    public function __construct(
        public EntityId $preset,
    ) {
    }
}
