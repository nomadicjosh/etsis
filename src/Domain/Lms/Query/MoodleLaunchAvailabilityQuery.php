<?php

declare(strict_types=1);

namespace Domain\Lms\Query;

use Codefy\QueryBus\Query;

/** Whether the signed-in person has a linked Moodle account to open. */
final readonly class MoodleLaunchAvailabilityQuery implements Query
{
}
