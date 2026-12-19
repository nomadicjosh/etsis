<?php

declare(strict_types=1);

namespace Domain\EnrollmentAgreement\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** A student's agreements, for staff or the student. */
final readonly class StudentAgreementsQuery implements Query
{
    public function __construct(
        public EntityId $student,
        public string $mode = 'staff',
        public ?EntityId $after = null,
    ) {
    }
}
