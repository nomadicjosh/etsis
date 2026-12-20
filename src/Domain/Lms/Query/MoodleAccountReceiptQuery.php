<?php

declare(strict_types=1);

namespace Domain\Lms\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** Audited read of Moodle's receipt for the original account request; changes no record. */
final readonly class MoodleAccountReceiptQuery implements Query
{
    public function __construct(
        public EntityId $person,
    ) {
    }
}
