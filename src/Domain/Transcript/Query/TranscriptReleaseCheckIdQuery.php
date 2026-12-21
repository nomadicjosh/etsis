<?php

declare(strict_types=1);

namespace Domain\Transcript\Query;

use Codefy\QueryBus\Query;

/** A new release-check identifier for a staff member allowed to change the setup. */
final readonly class TranscriptReleaseCheckIdQuery implements Query
{
    public function __construct()
    {
    }
}
