<?php

declare(strict_types=1);

namespace Domain\Gradebook\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** One page of a closed attempt's retained marks (an audited read). */
final readonly class RetainedMarksQuery implements Query
{
    public function __construct(
        public EntityId $student,
        public EntityId $section,
        public EntityId $enrollment,
        public string $kind,
        public ?EntityId $after,
        public ?EntityId $mark = null,
        public ?int $withdrawalSequence = null,
    ) {
    }
}
