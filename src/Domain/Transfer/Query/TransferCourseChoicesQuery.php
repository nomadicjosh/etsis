<?php

declare(strict_types=1);

namespace Domain\Transfer\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** Course versions a transfer award may accept. */
final readonly class TransferCourseChoicesQuery implements Query
{
    public function __construct(
        public EntityId $student,
        public EntityId $award,
        public ?string $cursor = null,
        public ?EntityId $course = null,
    ) {
    }
}
