<?php

declare(strict_types=1);

namespace Domain\Transcript\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** Reviews a request for preparation and seals the review proof; it changes no record. */
final readonly class ReviewTranscriptPreparationQuery implements Query
{
    public function __construct(
        public EntityId $request,
        public ?string $layoutCode = null,
        public ?EntityId $calculationProfile = null,
        /** @var list<string> */ public array $assignments = [],
    ) {
    }
}
