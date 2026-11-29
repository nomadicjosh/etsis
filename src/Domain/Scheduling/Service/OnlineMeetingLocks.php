<?php

declare(strict_types=1);

namespace Domain\Scheduling\Service;

use Domain\Shared\ValueObject\EntityId;

/** Prevent a live provider operation from racing staff reconciliation, including after a lease expires. */
interface OnlineMeetingLocks
{
    public function exclusively(EntityId $id, callable $work): mixed;
}
