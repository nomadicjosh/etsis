<?php

declare(strict_types=1);

namespace Domain\DegreeAudit\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** The receipt of a course group publication this actor recorded under the reviewed proof. */
final readonly class CourseGroupPublicationQuery implements Query
{
    public function __construct(
        public EntityId $id,
        #[\SensitiveParameter] public string $token,
    ) {
    }
}
