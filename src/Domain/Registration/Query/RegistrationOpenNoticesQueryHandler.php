<?php

declare(strict_types=1);

namespace Domain\Registration\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Registration\Service\RegistrationOpenService;

final readonly class RegistrationOpenNoticesQueryHandler implements QueryHandler
{
    public function __construct(
        private RegistrationOpenService $notices,
    ) {
    }

    public function handle(RegistrationOpenNoticesQuery|Query $query): array
    {
        /** @var RegistrationOpenNoticesQuery $query */
        return $this->notices->page($query->unreadOnly, $query->afterAt, $query->after);
    }
}
