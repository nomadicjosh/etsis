<?php

declare(strict_types=1);

namespace Domain\AcademicRecord\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\AcademicRecord\Service\AcademicUpdatesService;

/** The service authorizes the owner and verifies the notice against the current academic record. */
final readonly class AcademicUpdateQueryHandler implements QueryHandler
{
    public function __construct(private AcademicUpdatesService $updates)
    {
    }

    public function handle(AcademicUpdateQuery|Query $query): array
    {
        /** @var AcademicUpdateQuery $query */
        return $this->updates->detail($query->notice);
    }
}
