<?php

declare(strict_types=1);

namespace Domain\Catalog\Command;

use Codefy\CommandBus\Command;
use Domain\Shared\ValueObject\EntityId;

/** Saves the working program draft when the caller still holds its revision. */
final readonly class SaveProgramDraftCommand implements Command
{
    public function __construct(
        public EntityId $program,
        public string $code,
        public string $title,
        public ?string $description,
        public ?EntityId $department,
        public ?EntityId $academicLevel,
        public ?EntityId $award,
        public string $revision,
        public ?EntityId $school = null,
        public ?EntityId $fieldOfStudy = null,
        public ?EntityId $campus = null,
        public array $additionalCampuses = [],
        public array $additionalDepartments = [],
    ) {
    }
}
