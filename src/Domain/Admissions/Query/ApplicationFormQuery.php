<?php

declare(strict_types=1);

namespace Domain\Admissions\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** One application form, for staff who manage forms. */
final readonly class ApplicationFormQuery implements Query
{
    public function __construct(
        public EntityId $form,
    ) {
    }
}
