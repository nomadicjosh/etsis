<?php

declare(strict_types=1);

namespace Domain\AcademicRecord\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** The result of an archived CEU correction this actor confirmed; records nothing. */
final readonly class ArchivedCeuCorrectionQuery implements Query
{
    public function __construct(
        public EntityId $student,
        public EntityId $section,
        public EntityId $enrollment,
        public EntityId $award,
        public EntityId $operation,
        public int $version,
        public int $earnedMilli,
        public string $completedOn,
        #[\SensitiveParameter] public string $reason,
        #[\SensitiveParameter] public string $token,
    ) {
    }
}
