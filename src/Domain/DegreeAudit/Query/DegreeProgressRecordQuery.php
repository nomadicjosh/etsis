<?php

declare(strict_types=1);

namespace Domain\DegreeAudit\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** One recorded degree progress snapshot. */
final readonly class DegreeProgressRecordQuery implements Query
{
    public function __construct(
        public EntityId $student,
        public EntityId $pursuit,
        public EntityId $id,
        public string $channel,
    ) {
    }
}
