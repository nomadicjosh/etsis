<?php

declare(strict_types=1);

namespace Domain\Admissions\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** An application's current or selected answers. */
final readonly class ApplicationAnswersQuery implements Query
{
    public function __construct(
        public EntityId $application,
        public bool $mine,
        public ?EntityId $revision = null,
        public bool $original = false,
        public ?EntityId $expectedOwner = null,
    ) {
    }
}
