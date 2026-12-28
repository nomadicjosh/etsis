<?php

declare(strict_types=1);

namespace Domain\Transcript\Command;

use Codefy\CommandBus\Command;
use Domain\Shared\ValueObject\EntityId;
use Domain\Transcript\ValueObject\TranscriptHoldRelease;
use Domain\Transcript\ValueObject\TranscriptReleaseConfirmation;

/** Prepares and protects an official transcript document under the supplied operation. */
final readonly class PrepareTranscriptDocumentCommand implements Command
{
    public function __construct(
        public EntityId $request,
        public EntityId $operation,
        public string $revision,
        public bool $releaseReviewed,
        #[\SensitiveParameter] public string $reviewToken,
        public ?string $layoutCode = null,
        public ?TranscriptReleaseConfirmation $release = null,
        public ?EntityId $calculationProfile = null,
        /** @var list<string> */ public array $assignments = [],
        public ?TranscriptHoldRelease $holdRelease = null,
    ) {
    }
}
