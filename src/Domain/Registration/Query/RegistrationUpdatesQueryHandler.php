<?php

declare(strict_types=1);

namespace Domain\Registration\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Registration\Service\RegistrationUpdatesService;

/** The service authorizes the owner and rereads the page to detect concurrent changes. */
final readonly class RegistrationUpdatesQueryHandler implements QueryHandler
{
    public function __construct(private RegistrationUpdatesService $updates)
    {
    }

    public function handle(RegistrationUpdatesQuery|Query $query): array
    {
        /** @var RegistrationUpdatesQuery $query */
        return $this->updates->page($query->unreadOnly, $query->afterAt, $query->after);
    }
}
