<?php

declare(strict_types=1);

namespace Domain\Registration\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** The actor’s own drop receipt; staff name the student it belongs to. */
final readonly class CourseDropReceiptQuery implements Query
{
    public function __construct(
        public EntityId $operation,
        public ?EntityId $staffStudent = null,
    ) {
    }
}
