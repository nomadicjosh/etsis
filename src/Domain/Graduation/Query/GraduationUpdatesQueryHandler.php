<?php

declare(strict_types=1);

namespace Domain\Graduation\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Graduation\Service\GraduationUpdatesService;

/** The service authorizes the owner and rereads the page to detect concurrent changes. */
final readonly class GraduationUpdatesQueryHandler implements QueryHandler
{
    public function __construct(private GraduationUpdatesService $updates)
    {
    }

    public function handle(GraduationUpdatesQuery|Query $query): array
    {
        /** @var GraduationUpdatesQuery $query */
        return $this->updates->page($query->unreadOnly, $query->afterAt, $query->after);
    }
}
