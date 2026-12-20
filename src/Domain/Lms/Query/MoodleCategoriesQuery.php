<?php

declare(strict_types=1);

namespace Domain\Lms\Query;

use Codefy\QueryBus\Query;

/** Category sources matching a search, with their Moodle links. */
final readonly class MoodleCategoriesQuery implements Query
{
    public function __construct(
        public string $search,
    ) {
    }
}
