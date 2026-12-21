<?php

declare(strict_types=1);

namespace Domain\Gradebook\Command;

use Codefy\CommandBus\Command;
use Domain\Gradebook\ValueObject\CourseworkGradePolicy;
use Domain\Shared\ValueObject\EntityId;

/** Save a section's gradebook calculation and grade policy. */
final readonly class SaveGradebookCalculationCommand implements Command
{
    /**
     * @param array<mixed> $weights
     * @param array<mixed> $categories
     */
    public function __construct(
        public EntityId $section,
        public string $mode,
        public array $weights,
        public string $revision,
        public array $categories,
        public CourseworkGradePolicy $gradePolicy,
        public ?string $gradePolicyScope,
    ) {
    }
}
