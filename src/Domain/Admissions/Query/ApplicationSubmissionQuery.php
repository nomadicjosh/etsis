<?php

declare(strict_types=1);

namespace Domain\Admissions\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** A submitted application form and its answers. */
final readonly class ApplicationSubmissionQuery implements Query
{
    public function __construct(
        public EntityId $submission,
    ) {
    }
}
