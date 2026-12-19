<?php

declare(strict_types=1);

namespace Domain\Registration\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** The confirmation of a graduate-course decision the caller recorded under the reviewed proof. */
final readonly class GraduateCourseApprovalConfirmationQuery implements Query
{
    public function __construct(
        public EntityId $student,
        public EntityId $section,
        public EntityId $pursuit,
        public EntityId $operation,
        public string $action,
        public int $version,
        #[\SensitiveParameter] public string $reason,
        public string $revision,
        public string $effectiveAt,
        #[\SensitiveParameter] public string $reviewToken,
    ) {
    }
}
