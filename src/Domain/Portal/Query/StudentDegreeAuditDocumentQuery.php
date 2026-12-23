<?php

declare(strict_types=1);

namespace Domain\Portal\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** An unofficial PDF degree audit for one of the signed-in student's own pursuits. */
final readonly class StudentDegreeAuditDocumentQuery implements Query
{
    public function __construct(
        public EntityId $student,
        public EntityId $assignment,
    ) {
    }
}
