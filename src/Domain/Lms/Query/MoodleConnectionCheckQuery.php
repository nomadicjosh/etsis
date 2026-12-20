<?php

declare(strict_types=1);

namespace Domain\Lms\Query;

use Codefy\QueryBus\Query;

/** Audited capability check against the configured Moodle server; changes no record. */
final readonly class MoodleConnectionCheckQuery implements Query
{
}
