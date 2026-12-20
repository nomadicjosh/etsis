<?php

declare(strict_types=1);

namespace Domain\Student\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** Read a student's directory privacy choice. */
final readonly class StudentDirectoryPrivacyQuery implements Query
{
    public function __construct(
        public EntityId $student,
        public ?EntityId $person = null,
    ) {
    }
}
