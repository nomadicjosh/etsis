<?php

declare(strict_types=1);

namespace Domain\Portal\Command;

use Codefy\CommandBus\Command;
use Domain\Shared\ValueObject\EntityId;

/** Shows or hides a program on the website catalog under the reviewed operation. */
final readonly class PublishProgramListingCommand implements Command
{
    public function __construct(
        public EntityId $program,
        public ?EntityId $catalog,
        public bool $visible,
        public int $expected,
        public EntityId $operation,
        public string $revision,
        #[\SensitiveParameter] public string $token,
    ) {
    }
}
