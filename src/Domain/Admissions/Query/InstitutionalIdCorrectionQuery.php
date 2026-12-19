<?php

declare(strict_types=1);

namespace Domain\Admissions\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** The person after this editor's institutional ID correction. */
final readonly class InstitutionalIdCorrectionQuery implements Query
{
    public function __construct(
        public EntityId $person,
        public ?string $institutionalId,
        public int $identityVersion,
        #[\SensitiveParameter] public string $reason,
    ) {
    }
}
