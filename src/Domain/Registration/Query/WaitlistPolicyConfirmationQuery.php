<?php

declare(strict_types=1);

namespace Domain\Registration\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** The result of a waitlist policy the caller recorded under the reviewed proof. */
final readonly class WaitlistPolicyConfirmationQuery implements Query
{
    public function __construct(
        public EntityId $section,
        public EntityId $operation,
        public array $policy,
        public int $version,
        #[\SensitiveParameter] public string $reason,
        #[\SensitiveParameter] public string $reviewToken,
    ) {
    }
}
