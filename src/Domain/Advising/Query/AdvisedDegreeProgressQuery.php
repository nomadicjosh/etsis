<?php

declare(strict_types=1);

namespace Domain\Advising\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** An advisee's degree progress, read by their advisor (an audited read). */
final readonly class AdvisedDegreeProgressQuery implements Query
{
    public function __construct(
        public EntityId $student,
        public EntityId $pursuit,
    ) {
    }
}
