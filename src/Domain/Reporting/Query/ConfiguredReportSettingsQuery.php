<?php

declare(strict_types=1);

namespace Domain\Reporting\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** Reads back the settings a change accepted; records nothing. */
final readonly class ConfiguredReportSettingsQuery implements Query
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
