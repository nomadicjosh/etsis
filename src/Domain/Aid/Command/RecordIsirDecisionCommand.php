<?php

declare(strict_types=1);

namespace Domain\Aid\Command;

use Codefy\CommandBus\Command;
use Domain\Shared\ValueObject\EntityId;

/** Records a reviewed ISIR decision under its operation id. */
final readonly class RecordIsirDecisionCommand implements Command
{
    public function __construct(
        public EntityId $id,
        public int $version,
        public string $action,
        public string $choice,
        #[\SensitiveParameter] public string $reason,
        public EntityId $operation,
        #[\SensitiveParameter] public string $token,
        public bool $verified,
    ) {
    }
}
