<?php

declare(strict_types=1);

namespace Domain\Catalog\Command;

use Codefy\CommandBus\Command;
use Domain\Shared\ValueObject\EntityId;

/** Set or clear a term's default reporting group. */
final readonly class SaveTermReportingDefaultCommand implements Command
{
    public function __construct(
        public EntityId $term,
        public ?EntityId $group,
        public string $revision,
    ) {
    }
}
