<?php

declare(strict_types=1);

namespace Domain\Catalog\Command;

use Codefy\CommandBus\Command;
use Domain\Catalog\ValueObject\CourseText;
use Domain\Shared\ValueObject\EntityId;

/** Save a course's catalog text against the revision staff reviewed. */
final readonly class SaveCourseTextCommand implements Command
{
    public function __construct(
        public EntityId $course,
        public CourseText $text,
        public string $revision,
    ) {
    }
}
