<?php

declare(strict_types=1);

namespace Domain\HumanResources\Command;

use Codefy\CommandBus\Command;
use Domain\Shared\ValueObject\EntityId;

/** Assign a position under a caller-chosen id. */
final readonly class AssignEmployeePositionCommand implements Command
{
    public function __construct(
        public EntityId $employee,
        public EntityId $id,
        public EntityId $job,
        public int $jobVersion,
        public ?int $gradeVersion,
        public string $from,
        public ?string $through,
        public ?int $rateMinor,
        public ?int $weeklyMinutes,
        #[\SensitiveParameter] public string $reason,
        public ?EntityId $replaces,
        public ?int $replacedVersion,
    ) {
    }
}
