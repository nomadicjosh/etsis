<?php

declare(strict_types=1);

namespace Domain\Gradebook\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** The coursework scores accepted with a grade decision (an audited read). */
final readonly class AcceptedScoresQuery implements Query
{
    public function __construct(
        public EntityId $student,
        public EntityId $section,
        public EntityId $enrollment,
        public EntityId $credit,
        public int $decision,
        public ?int $page,
        public ?EntityId $assignment,
    ) {
    }
}
