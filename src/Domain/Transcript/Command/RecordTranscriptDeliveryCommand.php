<?php

declare(strict_types=1);

namespace Domain\Transcript\Command;

use Codefy\CommandBus\Command;
use DateTimeImmutable;
use Domain\Shared\ValueObject\EntityId;
use Domain\Transcript\ValueObject\TranscriptHoldRelease;
use Domain\Transcript\ValueObject\TranscriptReleaseConfirmation;

/** Records delivery of a prepared transcript under the supplied operation. */
final readonly class RecordTranscriptDeliveryCommand implements Command
{
    public function __construct(
        public EntityId $request,
        public EntityId $document,
        public EntityId $operation,
        public int $version,
        public DateTimeImmutable $deliveredAt,
        #[\SensitiveParameter] public string $evidence,
        #[\SensitiveParameter] public string $reviewToken,
        public ?TranscriptReleaseConfirmation $release = null,
        public ?TranscriptHoldRelease $holdRelease = null,
    ) {
    }
}
