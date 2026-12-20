<?php

declare(strict_types=1);

namespace Domain\Lms\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** Seal a proof for accepting or dismissing an imported result; records no decision. */
final readonly class MoodleGradeReviewQuery implements Query
{
    public function __construct(
        public EntityId $section,
        public EntityId $candidate,
        public int $revision,
        public string $action,
        public ?EntityId $grade,
        #[\SensitiveParameter] public string $reason,
        public ?string $effective = null,
        public ?EntityId $assignment = null,
    ) {
    }
}
