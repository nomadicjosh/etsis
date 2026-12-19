<?php

declare(strict_types=1);

namespace Domain\Registration\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** A page of a prerequisite exception's recorded history. */
final readonly class PrerequisitePermissionHistoryQuery implements Query
{
    public function __construct(
        public EntityId $student,
        public EntityId $pursuit,
        public EntityId $section,
        public ?string $cursor = null,
    ) {
    }
}
