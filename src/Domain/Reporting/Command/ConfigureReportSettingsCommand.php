<?php

declare(strict_types=1);

namespace Domain\Reporting\Command;

use Codefy\CommandBus\Command;
use Domain\Shared\ValueObject\EntityId;

/** Changes a report's result settings. */
final readonly class ConfigureReportSettingsCommand implements Command
{
    public function __construct(
        public EntityId $id,
        public EntityId $operation,
        public int $version,
        public string $mode,
        public ?int $days,
    ) {
    }
}
