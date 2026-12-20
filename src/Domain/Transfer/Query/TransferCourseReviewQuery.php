<?php

declare(strict_types=1);

namespace Domain\Transfer\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** Review an accepted course for a transfer award and seal its proof. */
final readonly class TransferCourseReviewQuery implements Query
{
    public function __construct(
        public EntityId $student,
        public EntityId $award,
        public EntityId $courseVersion,
        public int $version,
        #[\SensitiveParameter] public string $effectiveOn,
        #[\SensitiveParameter] public string $reason,
        public ?EntityId $course = null,
    ) {
    }
}
