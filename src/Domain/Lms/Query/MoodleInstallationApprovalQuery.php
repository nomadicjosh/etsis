<?php

declare(strict_types=1);

namespace Domain\Lms\Query;

use Codefy\QueryBus\Query;

/** The installation this administrator approved from the review; records nothing. */
final readonly class MoodleInstallationApprovalQuery implements Query
{
    public function __construct(
        #[\SensitiveParameter] public string $token,
    ) {
    }
}
