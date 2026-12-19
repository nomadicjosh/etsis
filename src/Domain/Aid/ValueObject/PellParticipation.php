<?php

declare(strict_types=1);

namespace Domain\Aid\ValueObject;

/** Whether the institution uses Pell, and whether Pell work has been recorded, which keeps it on. */
final readonly class PellParticipation
{
    /** Streams that count as Pell use. Recorded settings alone do not. */
    public const array USE_STREAMS = ['pell_award', 'pell_cash_payment', 'pell_overpayment', 'federal_exchange'];

    public function __construct(
        public string $id,
        public bool $enabled,
        public int $version,
        public bool $recorded,
    ) {
    }

    public function canTurnOff(): bool
    {
        return $this->enabled && !$this->recorded;
    }
}
