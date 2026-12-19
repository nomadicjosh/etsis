<?php

declare(strict_types=1);

namespace Domain\Admissions\Query;

use Codefy\QueryBus\Query;

/** Academic levels that can have a default application form. */
final readonly class ApplicationFormLevelsQuery implements Query
{
    public function __construct()
    {
    }
}
