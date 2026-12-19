<?php

declare(strict_types=1);

namespace Domain\Portal\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** The signed-in applicant's own applications, one page or one application. */
final readonly class OwnApplicationsQuery implements Query
{
    public function __construct(
        public ?EntityId $expectedPerson = null,
        public ?EntityId $after = null,
        public ?EntityId $application = null,
    ) {
    }
}
