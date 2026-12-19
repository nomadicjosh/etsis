<?php

declare(strict_types=1);

namespace Domain\Admissions\Query;

use Codefy\QueryBus\Query;
use Domain\Admissions\ValueObject\AdmissionRetentionDefinition;
use Domain\Shared\ValueObject\EntityId;

/** The outcome of this actor's published retention policy. */
final readonly class PublishedAdmissionRetentionPolicyQuery implements Query
{
    public function __construct(
        public EntityId $operation,
        public AdmissionRetentionDefinition $definition,
        public int $revision,
        #[\SensitiveParameter] public string $reason,
        #[\SensitiveParameter] public string $token,
    ) {
    }
}
