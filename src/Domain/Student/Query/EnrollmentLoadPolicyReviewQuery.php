<?php

declare(strict_types=1);

namespace Domain\Student\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** Reviews a load policy change and seals the proof that publishing requires. */
final readonly class EnrollmentLoadPolicyReviewQuery implements Query
{
    public function __construct(
        public ?EntityId $program,
        #[\SensitiveParameter] public ?array $definition,
        public string $revision,
        #[\SensitiveParameter] public string $reason,
    ) {
    }
}
