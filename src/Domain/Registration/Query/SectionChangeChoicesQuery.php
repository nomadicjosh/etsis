<?php

declare(strict_types=1);

namespace Domain\Registration\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** Replacement sections a student may move into from one current registration. */
final readonly class SectionChangeChoicesQuery implements Query
{
    public function __construct(
        public EntityId $student,
        public EntityId $from,
        public EntityId $enrollment,
        public bool $byStaff,
        public string $search = '',
        public ?EntityId $after = null,
    ) {
    }
}
