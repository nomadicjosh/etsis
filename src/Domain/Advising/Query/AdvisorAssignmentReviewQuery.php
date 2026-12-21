<?php

declare(strict_types=1);

namespace Domain\Advising\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** Review advisor assignment changes and issue their proof. */
final readonly class AdvisorAssignmentReviewQuery implements Query
{
    public function __construct(
        public EntityId $student,
        public EntityId $pursuit,
        public array $rows,
        public string $revision,
        #[\SensitiveParameter] public string $reason,
    ) {
    }
}
