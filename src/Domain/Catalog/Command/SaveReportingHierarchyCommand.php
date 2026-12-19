<?php

declare(strict_types=1);

namespace Domain\Catalog\Command;

use Codefy\CommandBus\Command;
use Domain\Shared\ValueObject\EntityId;

/** Set or clear a reporting group's parent. */
final readonly class SaveReportingHierarchyCommand implements Command
{
    public function __construct(
        public EntityId $group,
        public ?EntityId $parent,
        public string $revision,
    ) {
    }
}
