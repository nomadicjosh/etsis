<?php

declare(strict_types=1);

namespace Domain\AcademicCalendar\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** The academic year accepted under an operation. */
final readonly class AcademicYearReceiptQuery implements Query
{
    public function __construct(
        public EntityId $id,
        public EntityId $operation,
    ) {
    }
}
