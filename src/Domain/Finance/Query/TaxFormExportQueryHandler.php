<?php

declare(strict_types=1);

namespace Domain\Finance\Query;

use Codefy\QueryBus\Query;
use Codefy\QueryBus\QueryHandler;
use Domain\Finance\Service\TaxFormFiguresService;

final readonly class TaxFormExportQueryHandler implements QueryHandler
{
    public function __construct(private TaxFormFiguresService $figures)
    {
    }

    public function handle(TaxFormExportQuery|Query $query): array
    {
        /** @var TaxFormExportQuery $query */
        return $this->figures->export($query->year, $query->reason);
    }
}
