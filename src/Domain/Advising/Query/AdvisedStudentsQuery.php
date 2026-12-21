<?php

declare(strict_types=1);

namespace Domain\Advising\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** The students the signed-in advisor advises. */
final readonly class AdvisedStudentsQuery implements Query
{
    public function __construct(
        public string $search,
        public ?EntityId $after,
    ) {
    }
}
