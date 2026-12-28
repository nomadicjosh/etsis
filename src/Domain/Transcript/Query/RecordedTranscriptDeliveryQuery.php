<?php

declare(strict_types=1);

namespace Domain\Transcript\Query;

use Codefy\QueryBus\Query;
use DateTimeImmutable;
use Domain\Shared\ValueObject\EntityId;
use Domain\Transcript\ValueObject\TranscriptHoldRelease;
use Domain\Transcript\ValueObject\TranscriptReleaseConfirmation;

/** The delivery this staff member recorded under the operation, checked against the same input. */
final readonly class RecordedTranscriptDeliveryQuery implements Query
{
    public function __construct(
        public EntityId $request,
        public EntityId $document,
        public EntityId $operation,
        public int $version,
        public DateTimeImmutable $deliveredAt,
        #[\SensitiveParameter] public string $evidence,
        public ?TranscriptReleaseConfirmation $release = null,
        public ?TranscriptHoldRelease $holdRelease = null,
    ) {
    }
}
