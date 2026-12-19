<?php

declare(strict_types=1);

namespace Domain\EnrollmentAgreement\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** The caller's own recorded agreement decision, by its operation. */
final readonly class AgreementReceiptQuery implements Query
{
    public function __construct(
        public EntityId $operation,
        public string $mode,
        public ?EntityId $student = null,
        public ?string $requestHash = null,
    ) {
    }
}
