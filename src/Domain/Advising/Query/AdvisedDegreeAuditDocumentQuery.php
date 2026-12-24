<?php

declare(strict_types=1);

namespace Domain\Advising\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** An unofficial PDF degree audit of an advisee, read by their advisor (an audited read). */
final readonly class AdvisedDegreeAuditDocumentQuery implements Query
{
    public function __construct(
        public EntityId $student,
        public EntityId $pursuit,
    ) {
    }
}
