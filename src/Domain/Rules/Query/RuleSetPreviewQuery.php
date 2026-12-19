<?php

declare(strict_types=1);

namespace Domain\Rules\Query;

use Codefy\QueryBus\Query;

/** The records a rule group currently matches. */
final readonly class RuleSetPreviewQuery implements Query
{
    public function __construct(
        public array $rules,
    ) {
    }
}
