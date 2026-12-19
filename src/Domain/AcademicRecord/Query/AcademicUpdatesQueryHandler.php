<?php

declare(strict_types=1);

namespace Domain\AcademicRecord\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\AcademicRecord\Service\AcademicUpdatesService;

/** The service authorizes the owner and rereads the page to detect concurrent changes. */
final readonly class AcademicUpdatesQueryHandler implements QueryHandler
{
    public function __construct(private AcademicUpdatesService $updates)
    {
    }

    public function handle(AcademicUpdatesQuery|Query $query): array
    {
        /** @var AcademicUpdatesQuery $query */
        return $this->updates->page($query->unreadOnly, $query->afterAt, $query->after);
    }
}
