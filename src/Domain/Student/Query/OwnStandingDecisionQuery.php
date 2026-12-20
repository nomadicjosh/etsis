<?php

declare(strict_types=1);

namespace Domain\Student\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/**
 * Audited read of one of the student's own standing decisions.
 */
final readonly class OwnStandingDecisionQuery implements Query
{
    public function __construct(
        public EntityId $student,
        public EntityId $pursuit,
        public EntityId $reference,
    ) {
    }
}
