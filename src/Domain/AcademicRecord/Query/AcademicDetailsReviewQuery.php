<?php

declare(strict_types=1);

namespace Domain\AcademicRecord\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** Review academic dates and posting term together; it only seals a proof. */
final readonly class AcademicDetailsReviewQuery implements Query
{
    public function __construct(
        public EntityId $student,
        public EntityId $section,
        public EntityId $enrollment,
        #[\SensitiveParameter] public ?string $academicOn,
        #[\SensitiveParameter] public ?string $completedOn,
        public EntityId $postingTerm,
        public int $version,
        #[\SensitiveParameter] public string $reason,
        public string $effectiveOn,
    ) {
    }
}
