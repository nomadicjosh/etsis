<?php

declare(strict_types=1);

namespace Domain\Transcript\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** Academic standing definitions to choose for transcript release checks. */
final readonly class TranscriptStandingChoicesQuery implements Query
{
    public function __construct(
        public string $search = '',
        public ?EntityId $after = null,
    ) {
    }
}
