<?php

declare(strict_types=1);

namespace Domain\Aid\Command;

use Codefy\CommandBus\Command;
use Domain\Shared\ValueObject\EntityId;

/** Records a reviewed ISIR case action under its operation id. */
final readonly class RecordIsirCaseActionCommand implements Command
{
    public function __construct(
        public EntityId $id,
        public int $version,
        public string $action,
        #[\SensitiveParameter] public array $input,
        #[\SensitiveParameter] public string $reason,
        public bool $confirmed,
        public EntityId $operation,
        #[\SensitiveParameter] public string $token,
    ) {
    }
}
