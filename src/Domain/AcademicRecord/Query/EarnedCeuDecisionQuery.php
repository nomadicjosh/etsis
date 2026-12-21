<?php

declare(strict_types=1);

namespace Domain\AcademicRecord\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** The receipt of an earned CEU decision this actor confirmed; records nothing. */
final readonly class EarnedCeuDecisionQuery implements Query
{
    /** @param array<mixed> $decision */
    public function __construct(
        public EntityId $student,
        public EntityId $section,
        public EntityId $enrollment,
        #[\SensitiveParameter] public array $decision,
        #[\SensitiveParameter] public string $token,
    ) {
    }
}
