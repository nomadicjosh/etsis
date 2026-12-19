<?php

declare(strict_types=1);

namespace Domain\Registration\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** Section publication setup, with Moodle course options. */
final readonly class SectionPublicationSetupQuery implements Query
{
    public function __construct(
        public EntityId $section,
    ) {
    }
}
