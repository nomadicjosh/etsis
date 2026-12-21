<?php

declare(strict_types=1);

namespace Domain\Gradebook\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** A page of a class's certifications, newest first. */
final readonly class GradeCertificationsQuery implements Query
{
    public function __construct(
        public EntityId $section,
        public int $before,
    ) {
    }
}
