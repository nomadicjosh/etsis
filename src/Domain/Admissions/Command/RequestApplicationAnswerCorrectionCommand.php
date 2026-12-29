<?php

declare(strict_types=1);

namespace Domain\Admissions\Command;

use Codefy\CommandBus\Command;
use Domain\Shared\ValueObject\EntityId;

/** An applicant asks admissions to correct one submitted answer. */
final readonly class RequestApplicationAnswerCorrectionCommand implements Command
{
    public function __construct(
        public EntityId $application,
        public EntityId $request,
        public string $field,
        #[\SensitiveParameter] public mixed $value,
        #[\SensitiveParameter] public string $reason,
        public int $revision,
    ) {
    }
}
