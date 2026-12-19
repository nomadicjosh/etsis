<?php

declare(strict_types=1);

namespace Domain\Portal\Query;

use Codefy\QueryBus\Query;
use Domain\Registration\Enum\EnrollmentBasis;
use Domain\Shared\ValueObject\EntityId;

/** Review the signed-in student's own registration in one section; accounts without a profile see no student. */
final readonly class OwnRegistrationReviewQuery implements Query
{
    public function __construct(
        public EntityId $student,
        public EntityId $section,
        public ?int $creditsMilli = null,
        public EnrollmentBasis $basis = EnrollmentBasis::Standard,
        public ?EntityId $assignment = null,
    ) {
    }
}
