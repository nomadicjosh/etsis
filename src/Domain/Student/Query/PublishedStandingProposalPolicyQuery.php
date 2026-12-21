<?php

declare(strict_types=1);

namespace Domain\Student\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** The publication accepted under the id, as publishing answers it; records nothing. */
final readonly class PublishedStandingProposalPolicyQuery implements Query
{
    public function __construct(
        public EntityId $publication,
        public array $rules,
        public int $version,
        #[\SensitiveParameter] public string $reason,
        #[\SensitiveParameter] public string $reviewToken,
    ) {
    }
}
