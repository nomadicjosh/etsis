<?php

declare(strict_types=1);

namespace Domain\AcademicRecord\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** Review a course publication decision; it only seals a proof. */
final readonly class AcademicCourseReviewQuery implements Query
{
    public function __construct(
        public EntityId $student,
        public EntityId $section,
        public EntityId $enrollment,
        public EntityId $courseVersion,
        public int $version,
        public string $effectiveOn,
        #[\SensitiveParameter] public string $reason,
        public ?EntityId $course = null,
    ) {
    }
}
