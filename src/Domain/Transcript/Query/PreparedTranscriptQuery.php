<?php

declare(strict_types=1);

namespace Domain\Transcript\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;
use Domain\Transcript\ValueObject\TranscriptHoldRelease;
use Domain\Transcript\ValueObject\TranscriptReleaseConfirmation;

/** The document this staff member prepared under the operation, checked against the same choices. */
final readonly class PreparedTranscriptQuery implements Query
{
    public function __construct(
        public EntityId $request,
        public EntityId $operation,
        public string $revision,
        public ?string $layoutCode = null,
        public ?TranscriptReleaseConfirmation $release = null,
        public ?EntityId $calculationProfile = null,
        /** @var list<string> */ public array $assignments = [],
        public ?TranscriptHoldRelease $holdRelease = null,
    ) {
    }
}
