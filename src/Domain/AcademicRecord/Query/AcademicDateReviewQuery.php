<?php

declare(strict_types=1);

namespace Domain\AcademicRecord\Query;

use Codefy\QueryBus\Query;
use Domain\AcademicRecord\ValueObject\AcademicDateKind;
use Domain\Shared\ValueObject\EntityId;

/** Review one academic date; it only seals a proof. */
final readonly class AcademicDateReviewQuery implements Query
{
    public function __construct(
        public EntityId $student,
        public EntityId $section,
        public EntityId $enrollment,
        #[\SensitiveParameter] public ?string $date,
        public int $version,
        #[\SensitiveParameter] public string $reason,
        public AcademicDateKind $kind,
    ) {
    }
}
