<?php

declare(strict_types=1);

namespace Domain\Admissions\Command;

use Codefy\CommandBus\Command;
use Domain\Shared\ValueObject\EntityId;

/** The applicant cancels, or admissions approves (with the final answer) or declines, an answer correction. */
final readonly class ResolveApplicationAnswerCorrectionCommand implements Command
{
    public function __construct(
        public EntityId $application,
        public EntityId $request,
        public string $action,
        public int $version,
        public int $revision,
        #[\SensitiveParameter] public string $reason,
        #[\SensitiveParameter] public mixed $value = null,
        public ?EntityId $operation = null,
    ) {
    }
}
