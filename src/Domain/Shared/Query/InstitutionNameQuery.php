<?php

declare(strict_types=1);

namespace Domain\Shared\Query;

use Codefy\QueryBus\Query;

/** The institution's configured name, or null when none is set. Public, so it carries no reader. */
final readonly class InstitutionNameQuery implements Query
{
}
