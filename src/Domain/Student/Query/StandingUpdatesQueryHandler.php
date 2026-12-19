<?php

declare(strict_types=1);

namespace Domain\Student\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Student\Service\StandingUpdatesService;

/** The service authorizes the owner and rereads the page to detect concurrent changes. */
final readonly class StandingUpdatesQueryHandler implements QueryHandler
{
    public function __construct(private StandingUpdatesService $updates)
    {
    }

    public function handle(StandingUpdatesQuery|Query $query): array
    {
        /** @var StandingUpdatesQuery $query */
        return $this->updates->page($query->unreadOnly, $query->afterAt, $query->after);
    }
}
