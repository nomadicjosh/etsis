<?php

declare(strict_types=1);

namespace Domain\Reporting\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Reporting\Service\RelationalReportService;

/** The service authorizes, locks, verifies and audits. */
final readonly class ReportSettingsQueryHandler implements QueryHandler
{
    public function __construct(private RelationalReportService $service)
    {
    }

    public function handle(ReportSettingsQuery|Query $query): array
    {
        /** @var ReportSettingsQuery $query */
        return $this->service->reportSettings($query->id);
    }
}
