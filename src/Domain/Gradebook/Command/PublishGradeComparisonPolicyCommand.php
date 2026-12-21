<?php

declare(strict_types=1);

namespace Domain\Gradebook\Command;

use Codefy\CommandBus\Command;
use Domain\Shared\ValueObject\EntityId;

/** Publish reviewed grade-comparison rules as a new policy version. */
final readonly class PublishGradeComparisonPolicyCommand implements Command
{
    public function __construct(
        public EntityId $publication,
        public array $rules,
        public int $version,
        #[\SensitiveParameter] public string $reason,
        #[\SensitiveParameter] public string $token,
    ) {
    }
}
