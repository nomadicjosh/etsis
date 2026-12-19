<?php

declare(strict_types=1);

namespace Domain\Registration\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** The section publication this staff member confirmed under the reviewed proof. */
final readonly class SectionPublicationReceiptQuery implements Query
{
    public function __construct(
        public EntityId $section,
        #[\SensitiveParameter] public string $token,
    ) {
    }
}
