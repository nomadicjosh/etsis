<?php

declare(strict_types=1);

namespace Domain\Student\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** Load policies a registrar may select for a determination. */
final readonly class EnrollmentLoadPolicyChoicesQuery implements Query
{
    public function __construct(
        public EntityId $student,
        public EntityId $pursuit,
        public string $source,
        public ?string $cursor = null,
    ) {
    }
}
