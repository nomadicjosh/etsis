<?php

declare(strict_types=1);

namespace Domain\Portal\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** The signed-in student's own drop receipt. */
final readonly class OwnCourseDropReceiptQuery implements Query
{
    public function __construct(
        public EntityId $operation,
    ) {
    }
}
