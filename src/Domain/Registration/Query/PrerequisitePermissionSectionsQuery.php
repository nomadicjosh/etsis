<?php

declare(strict_types=1);

namespace Domain\Registration\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** Sections for which a prerequisite exception can be reviewed for a student's pursuit. */
final readonly class PrerequisitePermissionSectionsQuery implements Query
{
    public function __construct(
        public EntityId $student,
        public EntityId $pursuit,
        public string $search = '',
        public ?EntityId $after = null,
    ) {
    }
}
