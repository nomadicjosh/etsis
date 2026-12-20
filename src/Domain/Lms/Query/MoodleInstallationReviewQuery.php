<?php

declare(strict_types=1);

namespace Domain\Lms\Query;

use Codefy\QueryBus\Query;

/** Audited read of the Moodle installation that seals a proof for approval; records no approval. */
final readonly class MoodleInstallationReviewQuery implements Query
{
    public function __construct(
        #[\SensitiveParameter] public string $reason,
    ) {
    }
}
