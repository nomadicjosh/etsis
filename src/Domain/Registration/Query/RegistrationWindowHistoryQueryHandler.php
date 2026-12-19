<?php

declare(strict_types=1);

namespace Domain\Registration\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Registration\Service\RegistrationWindowService;

final readonly class RegistrationWindowHistoryQueryHandler implements QueryHandler
{
    public function __construct(
        private RegistrationWindowService $windows,
    ) {
    }

    public function handle(RegistrationWindowHistoryQuery|Query $query): array
    {
        /** @var RegistrationWindowHistoryQuery $query */
        return $this->windows->page($query->term, $query->cursor);
    }
}
