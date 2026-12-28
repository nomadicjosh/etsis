<?php

declare(strict_types=1);

namespace Domain\Transcript\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** A page of the transcript worklist. */
final readonly class TranscriptWorklistQuery implements Query
{
    public function __construct(
        public string $scope,
        public string $status,
        public string $search = '',
        public ?EntityId $after = null,
        public string $held = 'all',
    ) {
    }
}
