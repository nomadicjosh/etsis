<?php

declare(strict_types=1);

namespace Domain\AcademicCalendar\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** One academic term with its edit revision. */
final readonly class AcademicTermQuery implements Query
{
    public function __construct(
        public EntityId $id,
    ) {
    }
}
