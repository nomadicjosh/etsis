<?php

declare(strict_types=1);

namespace Domain\Lms\Query;

use Codefy\QueryBus\Query;

/** Audited check that Moodle still matches the approved installation; changes no record. */
final readonly class MoodleInstallationVerificationQuery implements Query
{
}
