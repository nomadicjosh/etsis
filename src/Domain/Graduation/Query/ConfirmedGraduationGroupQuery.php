<?php

declare(strict_types=1);

namespace Domain\Graduation\Query;

use Codefy\QueryBus\Query;

/** The result of a recorded ceremony group, read back without recording. */
final readonly class ConfirmedGraduationGroupQuery implements Query
{
    public function __construct(
        #[\SensitiveParameter] public array $reviews,
    ) {
    }
}
