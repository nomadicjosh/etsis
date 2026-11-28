<?php

declare(strict_types=1);

namespace Domain\Payments\Service;

interface ProcessorStatementGateway
{
    /** One bounded automatic-payout page. Return only minimized, normalized facts. */
    public function page(
        #[\SensitiveParameter] array $connection,
        string $payout,
        ?string $after = null,
    ): array;
}
