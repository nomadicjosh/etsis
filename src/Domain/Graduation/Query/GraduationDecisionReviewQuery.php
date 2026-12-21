<?php

declare(strict_types=1);

namespace Domain\Graduation\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** Reviews a graduation decision and seals a proof; nothing is recorded. */
final readonly class GraduationDecisionReviewQuery implements Query
{
    public function __construct(
        public EntityId $student,
        public EntityId $pursuit,
        public string $action,
        public array $request,
        #[\SensitiveParameter] public string $reason,
    ) {
    }
}
