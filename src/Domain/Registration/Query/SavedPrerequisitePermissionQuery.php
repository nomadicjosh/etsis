<?php

declare(strict_types=1);

namespace Domain\Registration\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** The caller's saved prerequisite exception decision under an operation. */
final readonly class SavedPrerequisitePermissionQuery implements Query
{
    public function __construct(
        public EntityId $student,
        public EntityId $pursuit,
        public EntityId $section,
        public EntityId $operation,
    ) {
    }
}
