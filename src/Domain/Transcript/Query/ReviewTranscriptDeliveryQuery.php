<?php

declare(strict_types=1);

namespace Domain\Transcript\Query;

use Codefy\QueryBus\Query;
use DateTimeImmutable;
use Domain\Shared\ValueObject\EntityId;
use Domain\Transcript\ValueObject\TranscriptHoldRelease;
use Domain\Transcript\ValueObject\TranscriptReleaseConfirmation;

/** Reviews a delivery and seals the review proof; it changes no record. */
final readonly class ReviewTranscriptDeliveryQuery implements Query
{
    public function __construct(
        public EntityId $request,
        public EntityId $document,
        public int $version,
        public DateTimeImmutable $deliveredAt,
        #[\SensitiveParameter] public string $evidence,
        public ?TranscriptReleaseConfirmation $release = null,
        public ?TranscriptHoldRelease $holdRelease = null,
    ) {
    }
}
