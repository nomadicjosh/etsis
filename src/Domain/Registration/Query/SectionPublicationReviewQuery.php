<?php

declare(strict_types=1);

namespace Domain\Registration\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** Review a section publication; seals a proof and records nothing. */
final readonly class SectionPublicationReviewQuery implements Query
{
    public function __construct(
        public EntityId $section,
        public string $startsOn,
        public string $endsOn,
        #[\SensitiveParameter] public string $reason,
        public bool $createInMoodle,
    ) {
    }
}
