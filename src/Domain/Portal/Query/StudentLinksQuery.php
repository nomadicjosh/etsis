<?php

declare(strict_types=1);

namespace Domain\Portal\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** The signed-in member's student records, limited to the expected profile owner. */
final readonly class StudentLinksQuery implements Query
{
    public function __construct(
        public ?EntityId $expectedPerson = null,
    ) {
    }
}
