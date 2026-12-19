<?php

declare(strict_types=1);

namespace Domain\Registration\Command;

use Codefy\CommandBus\Command;
use Domain\Registration\ValueObject\SectionChangeSelection;
use Domain\Shared\ValueObject\EntityId;

/** Drop one registration and register the replacement under the reviewed proof. */
final readonly class ChangeSectionCommand implements Command
{
    public function __construct(
        public EntityId $operation,
        public SectionChangeSelection $selection,
        public string $revision,
        #[\SensitiveParameter] public string $token,
        public bool $byStaff,
    ) {
    }
}
