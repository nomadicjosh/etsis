<?php

declare(strict_types=1);

namespace Domain\DegreeAudit\Command;

use Codefy\CommandBus\Command;
use Domain\Shared\ValueObject\EntityId;

/** Records a reviewed student requirement exception. */
final readonly class CommitRequirementAdjustmentCommand implements Command
{
    public function __construct(
        public EntityId $student,
        public EntityId $assignment,
        #[\SensitiveParameter] public string $token,
        public ?EntityId $specialization = null,
    ) {
    }
}
