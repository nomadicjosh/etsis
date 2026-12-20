<?php

declare(strict_types=1);

namespace Domain\DegreeAudit\Query;

use Codefy\QueryBus\Query;
use Domain\DegreeAudit\ValueObject\PursuitStart;
use Domain\Shared\ValueObject\EntityId;

/** Reviews a requirements assignment and seals its proof; records nothing. */
final readonly class StudentRequirementsReviewQuery implements Query
{
    public function __construct(
        public EntityId $student,
        public EntityId $assignment,
        public EntityId $template,
        public EntityId $requirementsVersion,
        public PursuitStart $pursuitStart,
        #[\SensitiveParameter] public string $reason,
    ) {
    }
}
