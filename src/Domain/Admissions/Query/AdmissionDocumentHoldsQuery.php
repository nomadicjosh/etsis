<?php

declare(strict_types=1);

namespace Domain\Admissions\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** The document holds covering an application and their history. */
final readonly class AdmissionDocumentHoldsQuery implements Query
{
    public function __construct(
        public EntityId $application,
        public ?EntityId $before = null,
    ) {
    }
}
