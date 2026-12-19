<?php

declare(strict_types=1);

namespace Domain\Registration\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** Review a proposed section waitlist policy; it seals a proof and changes nothing. */
final readonly class WaitlistPolicyReviewQuery implements Query
{
    public function __construct(
        public EntityId $section,
        public array $policy,
        public int $version,
        #[\SensitiveParameter] public string $reason,
    ) {
    }
}
