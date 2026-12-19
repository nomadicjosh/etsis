<?php

declare(strict_types=1);

namespace Domain\AcademicRecord\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** Reviews a registered credit correction and seals the proof that confirming requires. */
final readonly class RegisteredCreditReviewQuery implements Query
{
    public function __construct(
        public EntityId $student,
        public EntityId $section,
        public EntityId $enrollment,
        public int $expectedVersion,
        public int $expectedPosition,
        public int $registeredMilli,
        #[\SensitiveParameter] public string $reason,
        public bool $acknowledged,
    ) {
    }
}
