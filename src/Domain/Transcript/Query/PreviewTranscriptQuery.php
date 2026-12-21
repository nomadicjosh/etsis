<?php

declare(strict_types=1);

namespace Domain\Transcript\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** Renders the reviewed transcript against its review proof; it changes no record. */
final readonly class PreviewTranscriptQuery implements Query
{
    public function __construct(
        public EntityId $request,
        public EntityId $operation,
        public string $revision,
        #[\SensitiveParameter] public string $reviewToken,
        public ?string $layoutCode = null,
        public ?EntityId $calculationProfile = null,
        /** @var list<string> */ public array $assignments = [],
    ) {
    }
}
