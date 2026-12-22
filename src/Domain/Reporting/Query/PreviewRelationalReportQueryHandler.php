<?php

declare(strict_types=1);

namespace Domain\Reporting\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Reporting\Service\RelationalReportService;

/** The service authorizes, locks, verifies and audits. */
final readonly class PreviewRelationalReportQueryHandler implements QueryHandler
{
    public function __construct(private RelationalReportService $service)
    {
    }

    public function handle(PreviewRelationalReportQuery|Query $query): array
    {
        /** @var PreviewRelationalReportQuery $query */
        return $this->service->preview($query->definition, $query->offset);
    }
}
