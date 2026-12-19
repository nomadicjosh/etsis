<?php

declare(strict_types=1);

namespace Domain\Student\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** The receipt of the load policy publication this actor confirmed under the reviewed proof. */
final readonly class EnrollmentLoadPolicyPublicationQuery implements Query
{
    public function __construct(
        public ?EntityId $program,
        public EntityId $operation,
        #[\SensitiveParameter] public ?array $definition,
        public string $revision,
        #[\SensitiveParameter] public string $reason,
        #[\SensitiveParameter] public string $token,
    ) {
    }
}
