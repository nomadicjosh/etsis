<?php

declare(strict_types=1);

namespace Domain\Rules\Command;

use Codefy\CommandBus\Command;
use Domain\Shared\ValueObject\EntityId;

/** Record a course-rule revision under the identity the caller chose. */
final readonly class SaveCourseRuleCommand implements Command
{
    public function __construct(
        public EntityId $version,
        public ?EntityId $rule,
        public ?int $expectedRevision,
        public string $code,
        public string $title,
        public array $tree,
    ) {
    }
}
