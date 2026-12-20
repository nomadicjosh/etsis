<?php

declare(strict_types=1);

namespace Domain\Lms\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** The intake this staff member requested with this identifier and reason; records and queues nothing. */
final readonly class MoodleGradeIntakeQuery implements Query
{
    public function __construct(
        public EntityId $section,
        public EntityId $request,
        #[\SensitiveParameter] public string $reason,
    ) {
    }
}
