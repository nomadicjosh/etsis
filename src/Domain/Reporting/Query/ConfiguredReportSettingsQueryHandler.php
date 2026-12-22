<?php

declare(strict_types=1);

namespace Domain\Reporting\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Reporting\Service\RelationalReportService;

/** The service authorizes, locks, verifies and audits. */
final readonly class ConfiguredReportSettingsQueryHandler implements QueryHandler
{
    public function __construct(private RelationalReportService $service)
    {
    }

    public function handle(ConfiguredReportSettingsQuery|Query $query): array
    {
        /** @var ConfiguredReportSettingsQuery $query */
        return $this->service->configuredReport(
            $query->id,
            $query->operation,
            $query->version,
            $query->mode,
            $query->days,
        );
    }
}
