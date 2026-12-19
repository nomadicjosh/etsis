<?php

declare(strict_types=1);

namespace Domain\Admissions\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** A document's bytes and download name. */
final readonly class AdmissionDocumentContentQuery implements Query
{
    public function __construct(
        public EntityId $application,
        public EntityId $document,
        public bool $staff,
    ) {
    }
}
