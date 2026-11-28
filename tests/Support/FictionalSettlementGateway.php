<?php

declare(strict_types=1);

namespace Tests\Support;

use Domain\Payments\Service\SettlementGateway;

final class FictionalSettlementGateway implements SettlementGateway
{
    public array $items = [];
    public int $calls = 0;
    public function settlement(
        array $connection,
        string $kind,
        string $reference,
    ): array {
        $this->calls++;
        foreach ($this->items as $s) {
            if (
                $s["transaction_id"] === $reference ||
                $s["payout_id"] === $reference
            ) {
                return $s;
            }
        }
        throw new \DomainException("Unknown fictional settlement.");
    }
}
