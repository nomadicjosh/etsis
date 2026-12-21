<?php

declare(strict_types=1);

namespace Domain\Transcript\Query;

use Codefy\QueryBus\Query;

/** The current transcript release-check setup with its standing labels. */
final readonly class TranscriptReleasePolicyQuery implements Query
{
    public function __construct()
    {
    }
}
