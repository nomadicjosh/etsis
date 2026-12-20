<?php

declare(strict_types=1);

namespace Domain\Lms\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** Audited read of the saved decision for an operation; changes no decision. */
final readonly class MoodleGradeReceiptQuery implements Query
{
    public function __construct(
        public EntityId $section,
        public EntityId $candidate,
        public EntityId $operation,
    ) {
    }
}
