<?php

declare(strict_types=1);

namespace Domain\Tuition\Query;

use Codefy\QueryBus\Query;

/** The result of a confirmed tuition review; reading it records nothing. */
final readonly class ConfirmedTuitionReviewQuery implements Query
{
    public function __construct(
        #[\SensitiveParameter] public string $token,
    ) {
    }
}
