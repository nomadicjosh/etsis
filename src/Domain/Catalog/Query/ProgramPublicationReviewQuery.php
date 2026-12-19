<?php

declare(strict_types=1);

namespace Domain\Catalog\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** Seals a publication review for one academic year; it records nothing. */
final readonly class ProgramPublicationReviewQuery implements Query
{
    public function __construct(
        public EntityId $program,
        public EntityId $year,
        #[\SensitiveParameter] public string $reason,
    ) {
    }
}
