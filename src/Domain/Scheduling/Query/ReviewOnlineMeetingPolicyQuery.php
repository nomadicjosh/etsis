<?php

declare(strict_types=1);

namespace Domain\Scheduling\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** Seal a section meeting policy change for confirmation; records nothing. */
final readonly class ReviewOnlineMeetingPolicyQuery implements Query
{
    public function __construct(
        public EntityId $section,
        public int $version,
        public bool $enabled,
        public ?EntityId $connection,
        public string $reason,
    ) {
    }
}
