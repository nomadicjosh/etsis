<?php

declare(strict_types=1);

namespace Domain\AcademicRecord\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** A recorded academic date or posting decision (an audited read). */
final readonly class AcademicDateReceiptQuery implements Query
{
    public function __construct(
        public EntityId $student,
        public EntityId $section,
        public EntityId $enrollment,
        public EntityId $reference,
    ) {
    }
}
