<?php

declare(strict_types=1);

namespace Domain\Payments\Service;

interface SettlementGateway
{
    /** Authenticated, minimized business facts only; never an upstream response or credentials. */
    public function settlement(
        #[\SensitiveParameter] array $connection,
        string $kind,
        string $reference,
    ): array;
}
