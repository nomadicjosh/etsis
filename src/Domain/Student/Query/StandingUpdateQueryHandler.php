<?php

declare(strict_types=1);

namespace Domain\Student\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Student\Service\StandingUpdatesService;

/** The service authorizes the owner and verifies the notice against its recorded standing. */
final readonly class StandingUpdateQueryHandler implements QueryHandler
{
    public function __construct(private StandingUpdatesService $updates)
    {
    }

    public function handle(StandingUpdateQuery|Query $query): array
    {
        /** @var StandingUpdateQuery $query */
        return $this->updates->detail($query->notice);
    }
}
