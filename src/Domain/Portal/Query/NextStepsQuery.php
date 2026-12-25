<?php

declare(strict_types=1);

namespace Domain\Portal\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** The signed-in person's prioritized next steps, limited to the expected profile owner. */
final readonly class NextStepsQuery implements Query
{
    public function __construct(
        public ?EntityId $expectedPerson = null,
    ) {
    }
}
