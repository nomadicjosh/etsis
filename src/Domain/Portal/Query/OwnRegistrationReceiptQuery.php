<?php

declare(strict_types=1);

namespace Domain\Portal\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** The signed-in student's own registration receipt. */
final readonly class OwnRegistrationReceiptQuery implements Query
{
    public function __construct(
        public EntityId $student,
        public EntityId $operation,
    ) {
    }
}
