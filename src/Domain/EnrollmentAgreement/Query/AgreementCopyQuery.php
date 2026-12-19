<?php

declare(strict_types=1);

namespace Domain\EnrollmentAgreement\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** The signed copy of an agreement, as HTML or PDF. */
final readonly class AgreementCopyQuery implements Query
{
    public function __construct(
        public EntityId $agreement,
        public string $kind,
        public string $mode,
    ) {
    }
}
