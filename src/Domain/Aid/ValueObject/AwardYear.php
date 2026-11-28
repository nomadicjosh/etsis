<?php

declare(strict_types=1);

namespace Domain\Aid\ValueObject;

/** An award-year identity is independent of today's calendar and the installed import layouts. */
final readonly class AwardYear
{
    public function __construct(public int $startsIn)
    {
        if ($startsIn < 1900 || $startsIn > 9998) {
            throw new \InvalidArgumentException('Use a four-digit award-year start from 1900 through 9998.');
        }
    }

    public function label(): string
    {
        return sprintf('%d–%02d', $this->startsIn, ($this->startsIn + 1) % 100);
    }
}
