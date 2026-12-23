<?php

declare(strict_types=1);

namespace Domain\Scheduling\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** Seal a host link change for confirmation; records nothing. */
final readonly class ReviewOnlineMeetingHostQuery implements Query
{
    public function __construct(
        public EntityId $person,
        public EntityId $connection,
        public int $version,
        public string $host,
        public bool $enabled,
        public string $reason,
    ) {
    }
}
