<?php

declare(strict_types=1);

namespace Domain\Student\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** Terms for a pursuit's enrollment load, or for its recorded determinations. */
final readonly class EnrollmentLoadTermsQuery implements Query
{
    public function __construct(
        public EntityId $student,
        public EntityId $pursuit,
        public string $channel,
        public string $search,
        public bool $forRecords,
        public ?EntityId $after = null,
    ) {
    }
}
