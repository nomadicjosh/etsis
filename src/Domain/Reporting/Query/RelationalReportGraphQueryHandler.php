<?php

declare(strict_types=1);

namespace Domain\Reporting\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Reporting\Service\RelationalReportService;

/** The service authorizes, locks, verifies and audits. */
final readonly class RelationalReportGraphQueryHandler implements QueryHandler
{
    public function __construct(private RelationalReportService $service)
    {
    }

    public function handle(RelationalReportGraphQuery|Query $query): array
    {
        /** @var RelationalReportGraphQuery $query */
        return $this->service->graph($query->dataset, $query->aliases);
    }
}
