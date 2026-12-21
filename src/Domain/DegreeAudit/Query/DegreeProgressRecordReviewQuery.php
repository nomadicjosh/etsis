<?php

declare(strict_types=1);

namespace Domain\DegreeAudit\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** Reviews degree progress before recording it and seals a proof; nothing is recorded. */
final readonly class DegreeProgressRecordReviewQuery implements Query
{
    public function __construct(
        public EntityId $student,
        public EntityId $pursuit,
        #[\SensitiveParameter] public string $reason,
    ) {
    }
}
