<?php

declare(strict_types=1);

namespace Domain\Admissions\Query;

use Codefy\QueryBus\Query;
use Domain\Shared\ValueObject\EntityId;

/** A page of application forms for the form library. */
final readonly class ApplicationFormsQuery implements Query
{
    public function __construct(
        public string $search = '',
        public string $state = 'all',
        public ?EntityId $after = null,
    ) {
    }
}
