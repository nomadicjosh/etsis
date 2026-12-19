<?php

declare(strict_types=1);

namespace Domain\Admissions\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** A document's retention category history. */
final readonly class AdmissionDocumentClassificationHistoryQuery implements Query
{
    public function __construct(
        public EntityId $application,
        public EntityId $document,
        public ?EntityId $before = null,
    ) {
    }
}
