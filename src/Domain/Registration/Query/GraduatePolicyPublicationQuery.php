<?php

declare(strict_types=1);

namespace Domain\Registration\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** The result of a graduate policy publication this actor recorded under the reviewed proof. */
final readonly class GraduatePolicyPublicationQuery implements Query
{
    public function __construct(
        public EntityId $publication,
        public array $rules,
        public int $version,
        #[\SensitiveParameter] public string $reason,
        #[\SensitiveParameter] public string $token,
    ) {
    }
}
