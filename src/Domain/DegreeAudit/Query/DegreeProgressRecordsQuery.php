<?php

declare(strict_types=1);

namespace Domain\DegreeAudit\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** One page of recorded degree progress. */
final readonly class DegreeProgressRecordsQuery implements Query
{
    public function __construct(
        public EntityId $student,
        public EntityId $pursuit,
        public string $channel,
        public ?EntityId $after = null,
    ) {
    }
}
