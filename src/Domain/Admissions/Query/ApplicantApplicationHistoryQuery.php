<?php

declare(strict_types=1);

namespace Domain\Admissions\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** The applicant's own application history. */
final readonly class ApplicantApplicationHistoryQuery implements Query
{
    public function __construct(
        public EntityId $application,
        public ?string $cursor = null,
    ) {
    }
}
