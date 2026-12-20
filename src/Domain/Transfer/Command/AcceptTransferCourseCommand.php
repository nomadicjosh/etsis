<?php

declare(strict_types=1);

namespace Domain\Transfer\Command;

use Codefy\CommandBus\Command;
use Domain\Shared\ValueObject\EntityId;

/** Accept or replace the institutional course of a transfer award. */
final readonly class AcceptTransferCourseCommand implements Command
{
    public function __construct(
        public EntityId $student,
        public EntityId $award,
        #[\SensitiveParameter] public string $token,
    ) {
    }
}
