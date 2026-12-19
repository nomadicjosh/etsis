<?php

declare(strict_types=1);

namespace Domain\Registration\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** The course binding this staff member recorded under the reviewed proof. */
final readonly class SectionCourseBindingReceiptQuery implements Query
{
    public function __construct(
        public EntityId $section,
        #[\SensitiveParameter] public string $token,
    ) {
    }
}
