<?php

declare(strict_types=1);

namespace Domain\Reporting\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Reporting\Service\RelationalReportService;

/** The service authorizes, locks, verifies and audits. */
final readonly class RelationalReportExportPageQueryHandler implements QueryHandler
{
    public function __construct(private RelationalReportService $service)
    {
    }

    public function handle(RelationalReportExportPageQuery|Query $query): array
    {
        /** @var RelationalReportExportPageQuery $query */
        return $this->service->exportPage($query->id, $query->offset, $query->revision);
    }
}
