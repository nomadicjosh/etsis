<?php

declare(strict_types=1);

namespace Domain\Portal\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** Published sections in the public course catalog, filtered and paged. */
final readonly class SectionCatalogQuery implements Query
{
    public function __construct(
        public ?EntityId $term,
        public string $search = '',
        public ?EntityId $after = null,
        public ?EntityId $course = null,
        public ?EntityId $section = null,
    ) {
    }
}
