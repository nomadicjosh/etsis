<?php

declare(strict_types=1);

namespace Domain\Student\Command;

use Codefy\CommandBus\Command;
use Domain\Shared\ValueObject\EntityId;
use Domain\Student\ValueObject\EnrollmentLoadPolicySelection;

/** Records the reviewed load determination under the caller's operation. */
final readonly class RecordLoadDeterminationCommand implements Command
{
    public function __construct(
        public EntityId $student,
        public EntityId $pursuit,
        public EntityId $term,
        public EntityId $operation,
        public string $revision,
        #[\SensitiveParameter] public string $reason,
        #[\SensitiveParameter] public string $token,
        public ?EnrollmentLoadPolicySelection $selection,
    ) {
    }
}
