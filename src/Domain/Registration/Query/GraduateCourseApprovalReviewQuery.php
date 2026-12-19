<?php

declare(strict_types=1);

namespace Domain\Registration\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** Review a graduate-course approval decision; it seals a proof and changes nothing. */
final readonly class GraduateCourseApprovalReviewQuery implements Query
{
    public function __construct(
        public EntityId $student,
        public EntityId $section,
        public EntityId $pursuit,
        public string $action,
        public int $version,
        #[\SensitiveParameter] public string $reason,
    ) {
    }
}
