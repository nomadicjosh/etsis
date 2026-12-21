<?php

declare(strict_types=1);

namespace Domain\AcademicRecord\Command;

use Codefy\CommandBus\Command;
use Domain\AcademicRecord\ValueObject\AcademicDateDecisionScope;
use Domain\Shared\ValueObject\EntityId;

/** Record a reviewed academic date or academic details decision. */
final readonly class CommitAcademicDatesCommand implements Command
{
    public function __construct(
        public EntityId $student,
        public EntityId $section,
        #[\SensitiveParameter] public string $token,
        public AcademicDateDecisionScope $scope,
    ) {
    }
}
