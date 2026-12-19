<?php

declare(strict_types=1);

namespace Domain\Catalog\Command;

use Codefy\CommandBus\Command;
use Domain\Catalog\ValueObject\CurriculumComponentKind;
use Domain\Shared\ValueObject\EntityId;

/** Creates or edits a program curriculum component. A null id and revision request a new component under $newId. */
final readonly class SaveProgramSpecializationCommand implements Command
{
    public function __construct(
        public EntityId $program,
        public ?EntityId $id,
        public ?int $expectedRevision,
        public string $code,
        public string $title,
        public ?string $description,
        public bool $active,
        public CurriculumComponentKind $kind,
        public ?EntityId $department,
        public ?EntityId $parentMajor,
        public array $additionalDepartments,
        public ?EntityId $newId = null,
    ) {
    }
}
