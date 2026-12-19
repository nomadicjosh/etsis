<?php

declare(strict_types=1);

namespace Domain\Catalog\Query;

use Codefy\QueryBus\Query;

/** Labels for the chosen prerequisite courses. */
final readonly class PrerequisiteLabelsQuery implements Query
{
    public function __construct(
        public array $ids,
    ) {
    }
}
