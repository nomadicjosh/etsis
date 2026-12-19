<?php

declare(strict_types=1);

namespace Domain\Admissions\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** The receipt of an institutional ID correction, optionally matched to the original submission. */
final readonly class InstitutionalIdReceiptQuery implements Query
{
    public function __construct(
        public EntityId $person,
        public int $version,
        #[\SensitiveParameter] public ?array $submission = null,
    ) {
    }
}
