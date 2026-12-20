<?php

declare(strict_types=1);

namespace Domain\Lms\Query;

use Codefy\QueryBus\Query;

/** Sections matching a search, with their retained Moodle course links. */
final readonly class MoodleSectionDirectoryQuery implements Query
{
    public function __construct(
        public string $search,
    ) {
    }
}
