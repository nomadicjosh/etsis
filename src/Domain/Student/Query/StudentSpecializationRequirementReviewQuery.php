<?php

declare(strict_types=1);

namespace Domain\Student\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** Reviews a specialization requirements assignment and seals its proof; records nothing. */
final readonly class StudentSpecializationRequirementReviewQuery implements Query
{
    public function __construct(
        public EntityId $student,
        public EntityId $assignment,
        public EntityId $specialization,
        public string $revision,
        public EntityId $template,
        public EntityId $requirementsVersion,
        #[\SensitiveParameter] public string $reason,
    ) {
    }
}
