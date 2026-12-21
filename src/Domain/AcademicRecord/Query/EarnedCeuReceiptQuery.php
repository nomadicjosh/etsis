<?php

declare(strict_types=1);

namespace Domain\AcademicRecord\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** The saved receipt of this actor's earned CEU decision (an audited read). */
final readonly class EarnedCeuReceiptQuery implements Query
{
    public function __construct(
        public EntityId $student,
        public EntityId $section,
        public EntityId $enrollment,
        public EntityId $operation,
        public bool $compare = false,
    ) {
    }
}
