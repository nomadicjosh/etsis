<?php

declare(strict_types=1);

namespace Domain\Scheduling;

final readonly class OnlineMeetingPolicy
{
    public function __construct(
        public bool $enabled = false,
        public int $joinBeforeMinutes = 15,
    ) {
        if ($joinBeforeMinutes < 0 || $joinBeforeMinutes > 120) {
            throw new \InvalidArgumentException(
                "Use a meeting opening interval of zero through 120 minutes.",
            );
        }
    }
}
