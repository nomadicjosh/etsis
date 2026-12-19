<?php

declare(strict_types=1);

namespace Domain\Admissions\Query;

use Codefy\QueryBus\Query;

/** Published document retention policy revisions. */
final readonly class AdmissionRetentionPoliciesQuery implements Query
{
    public function __construct(
        public ?int $before = null,
    ) {
    }
}
