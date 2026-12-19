<?php

declare(strict_types=1);

namespace Domain\Catalog\Command;

use Codefy\CommandBus\Command;
use Domain\Shared\ValueObject\EntityId;

/** Replace a course's prerequisite policy against the revision staff reviewed. */
final readonly class SaveCoursePrerequisitesCommand implements Command
{
    public function __construct(
        public EntityId $course,
        public array $choices,
        public string $revision,
        public ?array $minimums,
        public ?array $gradePointsMilli,
        public ?array $corequisites,
        public ?int $minimumRequirements,
        public ?array $rule,
        public ?string $creditOrigin,
        public ?array $requirementCreditOrigins,
        public ?array $completionWindows,
        public ?array $equivalents,
    ) {
    }
}
