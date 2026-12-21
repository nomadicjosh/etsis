<?php

declare(strict_types=1);

namespace Domain\Graduation\Query;

use Codefy\QueryBus\Query;

/** Reviews a ceremony group and seals each member's proof; nothing is recorded. */
final readonly class GraduationGroupReviewQuery implements Query
{
    public function __construct(
        public array $candidates,
        #[\SensitiveParameter] public string $reason,
    ) {
    }
}
