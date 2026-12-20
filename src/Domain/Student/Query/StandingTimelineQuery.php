<?php

declare(strict_types=1);

namespace Domain\Student\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/**
 * Audited read of a pursuit's standing history.
 */
final readonly class StandingTimelineQuery implements Query
{
    public function __construct(
        public EntityId $student,
        public EntityId $pursuit,
        public ?string $cursor = null,
    ) {
    }
}
