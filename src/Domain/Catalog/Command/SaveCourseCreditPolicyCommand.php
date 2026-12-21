<?php

declare(strict_types=1);

namespace Domain\Catalog\Command;

use Codefy\CommandBus\Command;
use Domain\Catalog\ValueObject\CreditPolicy;
use Domain\Shared\ValueObject\EntityId;

/** Save a course's default credits and credit choices against the revision staff reviewed. */
final readonly class SaveCourseCreditPolicyCommand implements Command
{
    public function __construct(
        public EntityId $course,
        public int $creditsMilli,
        public CreditPolicy $policy,
        public string $revision,
    ) {
    }
}
