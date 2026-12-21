<?php

declare(strict_types=1);

namespace Domain\Student\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\DateRange;
use Domain\Shared\ValueObject\EntityId;
use Domain\Student\Enum\HiatusCode;
use Domain\Student\ValueObject\HiatusImpact;

/** The hiatus a start recorded, as the start answers it; records nothing. */
final readonly class StartedStudentHiatusQuery implements Query
{
    public function __construct(
        public EntityId $id,
        public EntityId $student,
        public HiatusCode $code,
        public DateRange $dates,
        #[\SensitiveParameter] public string $note,
        public HiatusImpact $impact,
    ) {
    }
}
