<?php

declare(strict_types=1);

namespace Domain\Catalog\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** The receipt of a program publication this actor recorded under the reviewed proof. */
final readonly class ProgramPublicationQuery implements Query
{
    public function __construct(
        public EntityId $program,
        #[\SensitiveParameter] public string $token,
    ) {
    }
}
