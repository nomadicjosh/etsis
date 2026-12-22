<?php

declare(strict_types=1);

namespace Domain\Aid\Command;

use Codefy\CommandBus\Command;
use Domain\Shared\ValueObject\EntityId;

/** Records a reviewed SAP policy, schedule or assessment under its operation id. */
final readonly class RecordSapAssessmentCommand implements Command
{
    public function __construct(
        public EntityId $id,
        public int $version,
        public ?EntityId $student,
        #[\SensitiveParameter] public array $input,
        #[\SensitiveParameter] public string $reason,
        public EntityId $operation,
        #[\SensitiveParameter] public string $token,
    ) {
    }
}
