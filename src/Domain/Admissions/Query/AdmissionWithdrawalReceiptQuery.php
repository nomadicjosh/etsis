<?php

declare(strict_types=1);

namespace Domain\Admissions\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** A protected withdrawal acknowledgement, optionally compared with the current request. */
final readonly class AdmissionWithdrawalReceiptQuery implements Query
{
    public function __construct(
        public EntityId $application,
        public EntityId $request,
        public EntityId $operation,
        public bool $mine,
        public bool $compare = false,
    ) {
    }
}
