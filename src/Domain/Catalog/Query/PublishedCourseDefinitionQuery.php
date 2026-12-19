<?php

declare(strict_types=1);

namespace Domain\Catalog\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** The receipt of a course publication this staff member recorded under the reviewed proof. */
final readonly class PublishedCourseDefinitionQuery implements Query
{
    public function __construct(
        public EntityId $course,
        #[\SensitiveParameter] public string $token,
    ) {
    }
}
