<?php

declare(strict_types=1);

namespace Domain\Shared\EventSourcing;

use Domain\Shared\ValueObject\EntityId;

/** Deployment-operator boundary, never a browser/reporting API. Does not run projectors or event handlers. */
interface HistoricalIntegrityVerifier
{
    public function verify(
        #[\SensitiveParameter] ?string $cursor = null,
        int $streamLimit = 10,
        int $eventLimit = 500,
    ): HistoryVerificationResult;

    /** @return array{status: 'verified'|'limited'|'changed'|'not_found', events_checked: int} */
    public function verifyStream(EntityId $reference, int $eventLimit = 500): array;

    /** @return array{status: 'verified'|'changed'|'not_found', events_checked: int} */
    public function verifyReceipt(EntityId $operation): array;
}
