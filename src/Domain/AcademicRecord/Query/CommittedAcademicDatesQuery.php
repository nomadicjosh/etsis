<?php

declare(strict_types=1);

namespace Domain\AcademicRecord\Query;

use Codefy\QueryBus\Query;
use Domain\AcademicRecord\ValueObject\AcademicDateDecisionScope;
use Domain\Shared\ValueObject\EntityId;

/** The academic date decision recorded under a review proof, as the store receipt. */
final readonly class CommittedAcademicDatesQuery implements Query
{
    public function __construct(
        public EntityId $student,
        public EntityId $section,
        #[\SensitiveParameter] public string $token,
        public AcademicDateDecisionScope $scope,
    ) {
    }
}
