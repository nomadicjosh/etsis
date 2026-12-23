<?php

declare(strict_types=1);

namespace Domain\Scheduling\Query;

use Codefy\QueryBus\Query;

/** The public campus event calendar. */
final readonly class PublicEventCalendarQuery implements Query
{
    public function __construct(
        public ?string $date = null,
        public string $view = 'month',
        public string $search = '',
    ) {
    }
}
