<?php

declare(strict_types=1);

namespace Domain\Aid\Query;

use Codefy\QueryBus\Query;

/** Reads Pell institution settings. */
final readonly class PellSettingsQuery implements Query
{
    public function __construct(
        public int $year,
        public ?int $version,
        public int $before,
    ) {
    }
}
