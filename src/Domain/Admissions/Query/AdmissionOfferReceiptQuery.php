<?php

declare(strict_types=1);

namespace Domain\Admissions\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** A protected offer confirmation receipt, optionally compared with the current offer. */
final readonly class AdmissionOfferReceiptQuery implements Query
{
    public function __construct(
        public EntityId $application,
        public EntityId $operation,
        public bool $mine,
        public bool $compare = false,
    ) {
    }
}
