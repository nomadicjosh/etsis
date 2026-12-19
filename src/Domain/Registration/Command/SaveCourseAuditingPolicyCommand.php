<?php

declare(strict_types=1);

namespace Domain\Registration\Command;

use Codefy\CommandBus\Command;
use Domain\Registration\ValueObject\CourseAuditing;
use Domain\Shared\ValueObject\EntityId;

/** Allow or stop auditing for a section against the reviewed revision. */
final readonly class SaveCourseAuditingPolicyCommand implements Command
{
    public function __construct(
        public EntityId $section,
        public ?CourseAuditing $policy,
        public string $revision,
    ) {
    }
}
