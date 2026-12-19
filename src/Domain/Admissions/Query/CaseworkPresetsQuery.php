<?php

declare(strict_types=1);

namespace Domain\Admissions\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** Checklist presets available to an application. */
final readonly class CaseworkPresetsQuery implements Query
{
    public function __construct(
        public EntityId $application,
        public string $search,
        public ?EntityId $after = null,
    ) {
    }
}
