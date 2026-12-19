<?php

declare(strict_types=1);

namespace Domain\Admissions\Query;

use Codefy\QueryBus\Query;
use Domain\Admissions\ValueObject\AdmissionRetentionDefinition;

/** Reviews a retention policy publication and issues the proof; nothing changes. */
final readonly class AdmissionRetentionPolicyReviewQuery implements Query
{
    public function __construct(
        public AdmissionRetentionDefinition $definition,
        public int $revision,
        #[\SensitiveParameter] public string $reason,
    ) {
    }
}
