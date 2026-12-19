<?php

declare(strict_types=1);

namespace Domain\Admissions\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** Whether this actor's hold decision was recorded, optionally compared with the current hold. */
final readonly class AdmissionDocumentHoldReceiptQuery implements Query
{
    public function __construct(
        public EntityId $application,
        public EntityId $operation,
        public bool $compare = false,
    ) {
    }
}
