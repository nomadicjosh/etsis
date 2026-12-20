<?php

declare(strict_types=1);

namespace Domain\Transfer\Command;

use Codefy\CommandBus\Command;
use Domain\Shared\ValueObject\EntityId;

/** Record reviewed academic dates or period for a transfer award. */
final readonly class RecordTransferAcademicDetailsCommand implements Command
{
    public function __construct(
        public EntityId $student,
        public EntityId $award,
        #[\SensitiveParameter] public string $token,
    ) {
    }
}
